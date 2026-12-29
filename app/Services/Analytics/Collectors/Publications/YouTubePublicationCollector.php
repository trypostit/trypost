<?php

declare(strict_types=1);

namespace App\Services\Analytics\Collectors\Publications;

use App\Dto\Analytics\DiscoveredPublication;
use App\Dto\Analytics\PublicationPage;
use App\Enums\Analytics\CollectionError;
use App\Enums\Analytics\PublicationContentType;
use App\Enums\SocialAccount\GatedFeature;
use App\Exceptions\Analytics\AnalyticsCollectionException;
use App\Models\SocialAccount;
use App\Support\ChannelPermissions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class YouTubePublicationCollector extends AbstractPublicationHistoryCollector
{
    private const PAGE_SIZE = 50;

    private const UPLOADS_PLAYLIST_CACHE_DAYS = 30;

    public function page(SocialAccount $account, ?string $cursor, CarbonImmutable $cutoff): PublicationPage
    {
        if (! ChannelPermissions::permits($account, GatedFeature::PostHistory)) {
            return PublicationPage::scopeMissing();
        }

        $api = config('trypost.platforms.youtube.data_api');
        $uploadsPlaylist = $this->uploadsPlaylist($account, (string) $api);
        $playlist = $this->get($account, "{$api}/playlistItems", [
            'part' => 'contentDetails',
            'playlistId' => $uploadsPlaylist,
            'maxResults' => self::PAGE_SIZE,
            'pageToken' => $cursor,
        ]);
        $videoIds = collect((array) $playlist->json('items', []))
            ->pluck('contentDetails.videoId')
            ->filter(fn (mixed $id): bool => is_string($id) && $id !== '')
            ->values();
        $videos = collect();

        if ($videoIds->isNotEmpty()) {
            $videosResponse = $this->get($account, "{$api}/videos", [
                'part' => 'snippet,contentDetails',
                'id' => $videoIds->implode(','),
            ]);
            $videos = collect((array) $videosResponse->json('items', []))->keyBy('id');
        }

        $publications = [];
        $crossedCutoff = false;
        $providerLimited = false;

        foreach ($videoIds as $videoId) {
            $row = $videos->get($videoId);

            if (! is_array($row)) {
                $providerLimited = true;

                continue;
            }

            $publishedAt = $this->publishedAt(data_get($row, 'snippet.publishedAt'));

            if (! $publishedAt) {
                $providerLimited = true;

                continue;
            }

            if ($publishedAt->lessThan($cutoff)) {
                $crossedCutoff = true;

                break;
            }

            $publications[] = $this->discovered($row, $publishedAt);
        }

        $nextCursor = data_get($playlist->json(), 'nextPageToken');
        $hasNext = is_string($nextCursor) && $nextCursor !== '' && ! $crossedCutoff;

        return new PublicationPage($publications, $hasNext ? $nextCursor : null, ! $hasNext, $providerLimited);
    }

    /**
     * @param  Collection<int, string>  $ids  at most 50, the most `videos.list` takes
     * @return Collection<string, array<string, mixed>>
     */
    public function videos(SocialAccount $account, Collection $ids): Collection
    {
        $response = $this->get($account, config('trypost.platforms.youtube.data_api').'/videos', [
            'part' => 'snippet,contentDetails',
            'id' => $ids->implode(','),
        ]);

        if (! is_array($response->json('items'))) {
            throw new AnalyticsCollectionException(CollectionError::Transient, 'YouTube answered without a video list');
        }

        return collect($response->json('items'))
            ->filter(fn (mixed $row): bool => is_array($row) && filled(data_get($row, 'id')))
            ->keyBy('id');
    }

    /** @return array<string, mixed> */
    public function channel(SocialAccount $account): array
    {
        $response = $this->get($account, config('trypost.platforms.youtube.data_api').'/channels', [
            'part' => 'snippet',
            'id' => $account->platform_user_id,
        ]);
        $channel = data_get($response->json('items'), 0);

        if (! is_array($channel)) {
            throw new AnalyticsCollectionException(CollectionError::Transient, 'YouTube answered without the channel');
        }

        return $channel;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function discovered(array $row, CarbonImmutable $publishedAt): DiscoveredPublication
    {
        $videoId = (string) data_get($row, 'id');
        $thumbnail = data_get($row, 'snippet.thumbnails.maxres.url')
            ?: data_get($row, 'snippet.thumbnails.high.url')
            ?: data_get($row, 'snippet.thumbnails.medium.url')
            ?: data_get($row, 'snippet.thumbnails.default.url');

        return new DiscoveredPublication(
            providerPostId: $videoId,
            publishedAt: $publishedAt,
            contentType: PublicationContentType::Video,
            contentTypeReported: false,
            providerContentType: 'video',
            permalink: "https://www.youtube.com/watch?v={$videoId}",
            excerpt: data_get($row, 'snippet.description') ?: data_get($row, 'snippet.title'),
            previewMetadata: filled($thumbnail) ? ['thumbnail_url' => $thumbnail] : null,
            providerMetadata: [
                'duration' => data_get($row, 'contentDetails.duration'),
                'short_classification' => 'unknown',
            ],
        );
    }

    public static function uploadsPlaylistCacheKey(SocialAccount $account): string
    {
        return "analytics:youtube-uploads:{$account->id}:{$account->platform_user_id}";
    }

    private function uploadsPlaylist(SocialAccount $account, string $api): string
    {
        return Cache::remember(
            self::uploadsPlaylistCacheKey($account),
            now()->addDays(self::UPLOADS_PLAYLIST_CACHE_DAYS),
            function () use ($account, $api): string {
                $channel = $this->get($account, "{$api}/channels", [
                    'part' => 'contentDetails',
                    'id' => $account->platform_user_id,
                    'maxResults' => 1,
                ]);
                $uploadsPlaylist = data_get($channel->json(), 'items.0.contentDetails.relatedPlaylists.uploads');

                if (! is_string($uploadsPlaylist) || $uploadsPlaylist === '') {
                    throw AnalyticsCollectionException::malformed('YouTube channel did not expose an uploads playlist');
                }

                return $uploadsPlaylist;
            },
        );
    }
}
