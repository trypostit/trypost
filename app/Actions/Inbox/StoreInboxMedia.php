<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Actions\Media\DeleteOwnedMedia;
use App\Dto\ImportedFile;
use App\Dto\RemoteFile;
use App\Events\InboxUpdated;
use App\Jobs\Inbox\StoreInboxMediaJob;
use App\Models\InboxMessage;
use App\Models\Media;
use App\Models\Workspace;
use App\Services\Media\RemoteMediaImporter;
use App\Support\Inbox\HoldsInboxMedia;
use App\Support\Inbox\InboxMediaSlots;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Uri;
use Throwable;

/**
 * Copies every file an inbox row links on a network into TryPost's
 * storage. Each copy is downloaded as a temporary upload, then
 * re-pointed to its row (the message, or the conversation for its subject and
 * participant), which owns it from then on.
 */
class StoreInboxMedia
{
    public static function dispatchFor(InboxMessage $message): void
    {
        if (InboxMediaSlots::pending($message) !== []) {
            StoreInboxMediaJob::dispatch(StoreInboxMediaJob::MESSAGE, $message->id)->afterCommit();
        }

        $conversation = $message->loadMissing('conversation')->conversation;

        if ($conversation && InboxMediaSlots::pending($conversation) !== []) {
            StoreInboxMediaJob::dispatch(StoreInboxMediaJob::CONVERSATION, $conversation->id)->afterCommit();
        }
    }

    /**
     * A file the network refuses for good (too large, a type TryPost does
     * not store, an address the SSRF guard refuses) is marked unstored and
     * its slot stays empty.
     * An unreachable one waits for the next attempt, or is marked unstored on
     * the last. Returns whether a file waits for another attempt.
     */
    public static function execute(HoldsInboxMedia $target, bool $lastAttempt, int $timeoutSeconds): bool
    {
        $pending = InboxMediaSlots::pending($target);

        if (blank($pending)) {
            return false;
        }

        $workspace = Workspace::query()->find($target->inboxWorkspaceId());

        if (blank($workspace)) {
            return false;
        }

        $importer = app(RemoteMediaImporter::class);
        $deadline = now()->addSeconds(intdiv($timeoutSeconds, 2));
        $results = [];
        $retry = false;

        foreach ($pending as $slot => $url) {
            $imported = $importer->import($workspace, self::remoteFile($url), InboxMediaSlots::allowedTypes($target, $slot), $timeoutSeconds, $deadline, followRedirects: true);

            if (! $imported->succeeded() && $imported->failure === ImportedFile::UNREACHABLE && ! $lastAttempt) {
                $retry = true;

                continue;
            }

            $results[] = ['slot' => $slot, 'url' => $url, 'stored' => $imported->media ?? InboxMediaSlots::UNSTORED];
        }

        self::write($target, $results);

        return $retry;
    }

    /**
     * Marks every pending file unstored, for a job that will not run again.
     */
    public static function giveUp(HoldsInboxMedia $target): void
    {
        self::write($target, collect(InboxMediaSlots::pending($target))
            ->map(fn (string $url, string $slot): array => ['slot' => $slot, 'url' => $url, 'stored' => InboxMediaSlots::UNSTORED])
            ->values()
            ->all());
    }

    /**
     * A slot whose pending link changed since the download (a newer read,
     * another job) keeps waiting for the new one, and the copy made for it is
     * deleted. A stored slot holds the copy's path.
     *
     * @param  list<array{slot: string, url: string, stored: Media|string}>  $results
     */
    private static function write(HoldsInboxMedia $target, array $results): void
    {
        if ($results === []) {
            return;
        }

        $downloaded = collect($results)->pluck('stored')->filter(fn (Media|string $stored): bool => $stored instanceof Media)->map(fn (Media $media): string => $media->id)->values()->all();

        try {
            $adopted = DB::transaction(function () use ($target, $results, $downloaded): int {
                $locked = $target::query()->whereKey($target->getKey())->lockForUpdate()->first();

                if (! $locked) {
                    DeleteOwnedMedia::forRows($downloaded);

                    return 0;
                }

                $source = InboxMediaSlots::source($locked);
                $discarded = [];
                $adopted = 0;

                foreach ($results as $result) {
                    $slot = data_get($result, 'slot');
                    $stored = data_get($result, 'stored');

                    if (InboxMediaSlots::pendingLinkOf($source, $slot) !== data_get($result, 'url') || filled(InboxMediaSlots::markerOf($source, $slot))) {
                        if ($stored instanceof Media) {
                            $discarded[] = $stored->id;
                        }

                        continue;
                    }

                    if ($stored instanceof Media) {
                        $stored->update([
                            $locked->inboxMediaOwnerColumn() => $locked->getKey(),
                            'mediable_type' => null,
                            'mediable_id' => null,
                            'collection' => Media::COLLECTION_MEDIA,
                            'upload_token' => null,
                        ]);
                        data_set($source, $slot, $stored->path);
                        $adopted++;
                    }

                    $source = InboxMediaSlots::withMarker($source, $slot, $stored instanceof Media ? $stored->id : $stored);
                }

                DeleteOwnedMedia::forRows($discarded);

                $locked->timestamps = false;
                $locked->forceFill($source)->save();

                return $adopted;
            });
        } catch (Throwable $exception) {
            DB::transaction(fn () => DeleteOwnedMedia::forRows($downloaded));

            throw $exception;
        }

        if ($adopted > 0) {
            InboxUpdated::dispatch((string) $target->inboxWorkspaceId(), $target->inboxConversationKey());
        }
    }

    /**
     * Network links often carry no file name (`/ig_messaging_cdn/?asset_id=…`),
     * so a name without an extension is left for the importer to derive from
     * the file's type.
     */
    private static function remoteFile(string $url): RemoteFile
    {
        $name = Str::afterLast(Uri::of($url)->path(), '/');

        if (blank(pathinfo($name, PATHINFO_EXTENSION))) {
            return new RemoteFile($url, '');
        }

        return new RemoteFile($url, $name);
    }
}
