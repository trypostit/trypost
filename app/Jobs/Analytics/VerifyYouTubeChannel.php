<?php

declare(strict_types=1);

namespace App\Jobs\Analytics;

use App\Actions\Analytics\RefreshYouTubeChannelIdentity;
use App\Actions\Media\DeleteOwnedMedia;
use App\Actions\Post\DeleteChannelPosts;
use App\Enums\Analytics\PublicationAvailability;
use App\Enums\Post\Origin;
use App\Enums\Post\PublishStatus;
use App\Enums\SocialAccount\GatedFeature;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\Analytics\AnalyticsCollectionException;
use App\Jobs\Post\ImportExternalPostMedia;
use App\Models\AnalyticsPublication;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Analytics\Collectors\Publications\YouTubePublicationCollector;
use App\Support\Analytics\YouTubeDataLifetime;
use App\Support\ChannelPermissions;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * YouTube's API policy keeps stored statistics only while the video's existence
 * is confirmed every 30 days, and other stored data only when refreshed within
 * 30 days, so every stored video of the channel is read again here.
 */
class VerifyYouTubeChannel implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const int VERIFY_DAYS_BEFORE_EXPIRY = 9;

    private const int BATCH_SIZE = 50;

    private const array RETRIED_CATEGORIES = ['transient', 'rate_limited'];

    public int $tries = 3;

    public int $timeout = 600;

    public int $uniqueFor = 3600;

    public function __construct(public string $socialAccountId)
    {
        $this->onQueue('analytics');
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [300, 1800];
    }

    public function uniqueId(): string
    {
        return $this->socialAccountId;
    }

    public function handle(YouTubePublicationCollector $collector): void
    {
        $channel = SocialAccount::query()
            ->where('platform', Platform::YouTube)
            ->connected()
            ->find($this->socialAccountId);

        if (blank($channel)) {
            return;
        }

        if (! $channel->isUsableByItsAccount()) {
            return;
        }

        if (! ChannelPermissions::permits($channel, GatedFeature::PostHistory)) {
            return;
        }

        try {
            $this->verify($channel, $collector);
        } catch (AnalyticsCollectionException $exception) {
            if (in_array($exception->category, self::RETRIED_CATEGORIES, true)) {
                throw $exception;
            }

            $this->fail($exception);
        }
    }

    private function verify(SocialAccount $channel, YouTubePublicationCollector $collector): void
    {
        $channelRow = $collector->channel($channel);
        $readStartedAt = CarbonImmutable::now('UTC')->startOfSecond();
        $missing = collect();

        $this->storedVideos($channel)->chunkById(self::BATCH_SIZE, function (Collection $videos) use ($channel, $collector, $missing): void {
            $rows = $collector->videos($channel, $videos->pluck('remote_id'));

            foreach ($videos as $video) {
                $row = $rows->get($video->remote_id);

                if (blank($row)) {
                    $missing->push($video->id);

                    continue;
                }

                $this->refresh($video, $row, $collector);
            }
        });

        $this->confirmMissing($channel, $missing, $collector, $readStartedAt);

        RefreshYouTubeChannelIdentity::from($channel, $channelRow);
        YouTubeDataLifetime::renew($channel);
    }

    /**
     * @return Builder<AnalyticsPublication>
     */
    private function storedVideos(SocialAccount $channel): Builder
    {
        return AnalyticsPublication::query()
            ->forProviderIdentity($channel)
            ->with('post:id,origin,publish_status');
    }

    /**
     * @param  SupportCollection<int, string>  $publicationIds
     */
    private function confirmMissing(SocialAccount $channel, SupportCollection $publicationIds, YouTubePublicationCollector $collector, CarbonImmutable $readStartedAt): void
    {
        foreach ($publicationIds as $publicationId) {
            $video = $this->storedVideos($channel)->find($publicationId);

            if (blank($video)) {
                continue;
            }

            $row = $collector->videos($channel, collect([$video->remote_id]))->get($video->remote_id);

            if (filled($row)) {
                $this->refresh($video, $row, $collector);

                continue;
            }

            $this->forget($video, $readStartedAt);
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function refresh(AnalyticsPublication $video, array $row, YouTubePublicationCollector $collector): void
    {
        $discovered = $collector->discovered($row, $video->provider_published_at->toImmutable());
        $post = $video->post;

        DB::transaction(function () use ($video, $discovered, $post): void {
            $wasDeleted = $video->availability === PublicationAvailability::Deleted;

            $video->forceFill([
                'excerpt' => $discovered->excerpt,
                'preview_metadata' => $discovered->previewMetadata,
                'provider_synced_at' => now(),
                'availability' => PublicationAvailability::Available,
            ])->save();

            if ($wasDeleted && $post?->publish_status === PublishStatus::Deleted) {
                Post::query()->find($post->id)?->markPublicationRestored();
            }

            if ($post?->origin !== Origin::Network) {
                return;
            }

            DeleteOwnedMedia::forPosts([$post->id]);
            Post::withoutTimestamps(fn () => $post->forceFill([
                'content' => Str::trim((string) $discovered->excerpt),
                'media' => [],
            ])->saveQuietly());
            ImportExternalPostMedia::dispatch($post->id)->afterCommit();
        });
    }

    /**
     * Under the row lock discovery writes with, so a sync that saw the video
     * since this read started keeps it.
     */
    private function forget(AnalyticsPublication $video, CarbonImmutable $readStartedAt): void
    {
        DB::transaction(function () use ($video, $readStartedAt): void {
            $current = AnalyticsPublication::query()->lockForUpdate()->with('post')->find($video->id);

            if (blank($current) || $current->last_seen_at?->greaterThanOrEqualTo($readStartedAt)) {
                return;
            }

            $post = $current->post;
            $current->delete();

            if (blank($post)) {
                return;
            }

            if ($post->origin === Origin::Network) {
                DeleteChannelPosts::importedPost($post);

                return;
            }

            $post->markPublicationDeleted();
        });
    }
}
