<?php

declare(strict_types=1);

namespace App\Jobs\Analytics;

use App\Actions\Media\DeleteOwnedMedia;
use App\Actions\Post\DeleteChannelPosts;
use App\Enums\Analytics\PublicationAvailability;
use App\Enums\Post\Origin;
use App\Enums\Post\PublishStatus;
use App\Enums\SocialAccount\GatedFeature;
use App\Enums\SocialAccount\Platform;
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

/**
 * YouTube's API policy keeps stored statistics only while the video's existence
 * is confirmed every 30 days, and other stored data only when refreshed within
 * 30 days, so every stored video of the channel is read again here.
 */
class VerifyYouTubeChannel implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const int VERIFY_AFTER_DAYS = 20;

    private const int BATCH_SIZE = 50;

    public int $tries = 1;

    public int $timeout = 600;

    public int $uniqueFor = 3600;

    public function __construct(public string $socialAccountId)
    {
        $this->onQueue('analytics');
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
            ->usableByItsAccount()
            ->find($this->socialAccountId);

        if (blank($channel) || ! ChannelPermissions::permits($channel, GatedFeature::PostHistory)) {
            return;
        }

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

        SocialAccount::query()->whereKey($channel->id)->toBase()->update(['youtube_verified_at' => now()]);
        YouTubeDataLifetime::renew($channel);
    }

    /**
     * @return Builder<AnalyticsPublication>
     */
    private function storedVideos(SocialAccount $channel): Builder
    {
        return AnalyticsPublication::query()
            ->where('workspace_id', $channel->workspace_id)
            ->where('network', Platform::YouTube->network())
            ->where('platform_user_id', $channel->platform_user_id)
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
            Post::query()->whereKey($post->id)->toBase()->update([
                'content' => trim((string) $discovered->excerpt),
                'media' => json_encode([]),
            ]);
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
                DeleteChannelPosts::imported($post);

                return;
            }

            $post->markPublicationDeleted();
        });
    }
}
