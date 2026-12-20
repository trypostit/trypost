<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Enums\Media\Type as MediaType;
use App\Models\Media;
use App\Models\User;
use App\Models\Workspace;
use App\Support\HeicConverter;
use App\Support\VideoProbe;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ChunkedAssetReceiver
{
    public function __construct(private readonly ChunkedCloudUploader $cloud) {}

    public static function chunkDirectory(): string
    {
        return storage_path('app/private/chunks');
    }

    public function receive(
        Workspace $workspace,
        User $user,
        string $fileName,
        string $chunk,
        int $rangeStart,
        int $rangeEnd,
        int $totalSize,
        string $attemptId,
        ?float $duration = null,
    ): ChunkReceipt {
        $identifier = md5("{$user->id}{$fileName}{$totalSize}{$attemptId}");
        $meta = $this->videoMeta($fileName, $duration);

        return $this->cloud->shouldUseMultipart($fileName)
            ? $this->receiveViaMultipart($workspace, $identifier, $fileName, $chunk, $rangeStart, $rangeEnd, $totalSize, $meta)
            : $this->receiveViaLocalAssemble($workspace, $identifier, $fileName, $chunk, $rangeStart, $rangeEnd, $totalSize, $meta);
    }

    /**
     * The assembled bytes must be a type the allow-list accepts, and fit the
     * cap of the type its name announced and of the type its bytes are, so
     * neither a renamed file nor a declared size smaller than the bytes sent
     * gets past the per-type limit.
     */
    private static function assertWithinCap(string $fileName, string $mimeType, int $size): void
    {
        if (MediaType::fromMime($mimeType) === null && ! HeicConverter::isHeicMime($mimeType) && ! HeicConverter::isSequenceMime($mimeType)) {
            throw ValidationException::withMessages([
                'file_name' => __('posts.composer.upload_errors.unsupported_type'),
            ]);
        }

        $type = collect([MediaType::fromExtension(MediaType::extensionOf($fileName)), MediaType::classify($mimeType)])
            ->filter()
            ->sortBy(fn (MediaType $type): int => $type->maxSizeInBytes())
            ->first();

        if ($type !== null && $size > $type->maxSizeInBytes()) {
            throw ValidationException::withMessages([
                'total_size' => __('posts.composer.upload_errors.too_large', ['size' => $type->maxSizeInMb()]),
            ]);
        }
    }

    /**
     * @return array{duration?: float}
     */
    private function videoMeta(string $fileName, ?float $duration): array
    {
        if (MediaType::classify(null, $fileName) !== MediaType::Video) {
            return [];
        }

        return VideoProbe::durationMeta($duration);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function receiveViaMultipart(
        Workspace $workspace,
        string $identifier,
        string $fileName,
        string $chunk,
        int $rangeStart,
        int $rangeEnd,
        int $totalSize,
        array $meta,
    ): ChunkReceipt {
        $result = $this->cloud->receiveChunk(
            $identifier,
            $fileName,
            $chunk,
            $rangeStart,
            $rangeEnd,
            $totalSize,
        );

        if (! data_get($result, 'done')) {
            return ChunkReceipt::inProgress((int) data_get($result, 'progress'));
        }

        $path = (string) data_get($result, 'path');
        $mimeType = (string) data_get($result, 'mime_type');
        $size = (int) data_get($result, 'size');

        try {
            self::assertWithinCap($fileName, $mimeType, $size);

            $media = $workspace->addMediaFromStoredPath(
                $path,
                $fileName,
                $mimeType,
                $size,
                Media::COLLECTION_UPLOADS,
                $this->withCloudVideoMeta($meta, $mimeType, $path, $size),
            );
        } catch (Throwable $exception) {
            Storage::delete($path);

            throw $exception;
        }

        return ChunkReceipt::completed($media);
    }

    /**
     * The multipart object never touches local disk, so the probe reads the
     * atom headers straight from object storage with ranged GETs.
     *
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function withCloudVideoMeta(array $meta, string $mimeType, string $path, int $fileSize): array
    {
        if (MediaType::classify($mimeType) !== MediaType::Video) {
            return $meta;
        }

        $videoMeta = rescue(fn (): array => VideoProbe::fromReader(
            fn (int $offset, int $length): string => $this->cloud->readRange($path, $offset, $length),
            $fileSize,
        ), [], report: false);

        return [...$meta, ...$videoMeta];
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function receiveViaLocalAssemble(
        Workspace $workspace,
        string $identifier,
        string $fileName,
        string $chunk,
        int $rangeStart,
        int $rangeEnd,
        int $totalSize,
        array $meta,
    ): ChunkReceipt {
        $tempFile = self::chunkDirectory()."/{$identifier}";

        if (! is_dir(dirname($tempFile))) {
            mkdir(dirname($tempFile), 0755, true);
        }

        $received = is_file($tempFile) ? (int) filesize($tempFile) : 0;

        if (strlen($chunk) !== ($rangeEnd - $rangeStart + 1) || $rangeEnd >= $totalSize || $rangeStart > $received) {
            throw ValidationException::withMessages([
                'range_start' => __('posts.composer.upload_errors.server'),
            ]);
        }

        if ($rangeStart < $received) {
            return ChunkReceipt::inProgress((int) round($received / $totalSize * 100));
        }

        file_put_contents($tempFile, $chunk, FILE_APPEND);

        if (($rangeEnd + 1) < $totalSize) {
            return ChunkReceipt::inProgress((int) round(($rangeEnd + 1) / $totalSize * 100));
        }

        try {
            self::assertWithinCap($fileName, (string) File::mimeType($tempFile), (int) filesize($tempFile));

            $media = $workspace->addMediaFromPath($tempFile, $fileName, Media::COLLECTION_UPLOADS, $meta);
        } finally {
            @unlink($tempFile);
        }

        return ChunkReceipt::completed($media);
    }
}
