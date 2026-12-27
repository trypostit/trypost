<?php

declare(strict_types=1);

namespace App\Services\Analytics\Collectors\Publications;

use App\Dto\Analytics\DiscoveredPublication;
use App\Dto\Analytics\PublicationPage;
use App\Enums\Analytics\FacebookMediaKey;
use App\Enums\Analytics\PublicationContentType;
use App\Enums\SocialAccount\GatedFeature;
use App\Models\SocialAccount;
use App\Support\ChannelPermissions;
use Carbon\CarbonImmutable;
use Throwable;

class FacebookPublicationCollector extends AbstractMetaPublicationCollector implements FindsPublication
{
    private const PAGE_SIZE = 50;

    private const FIELDS = 'id,message,created_time,permalink_url,status_type,attachments{media_type,type,url,media,target,subattachments}';

    public function page(
        SocialAccount $account,
        ?string $cursor,
        CarbonImmutable $cutoff,
    ): PublicationPage {
        if (! ChannelPermissions::permits($account, GatedFeature::PostHistory)) {
            return PublicationPage::scopeMissing();
        }

        $response = $this->get(
            $account,
            config('trypost.platforms.facebook.graph_api')."/{$account->platform_user_id}/published_posts",
            ['fields' => self::FIELDS, 'limit' => self::PAGE_SIZE, 'after' => $cursor],
        );
        $publications = [];
        $crossedCutoff = false;
        $providerLimited = false;

        foreach ((array) $response->json('data', []) as $row) {
            $publishedAt = $this->publishedAt(data_get($row, 'created_time'));

            if (! $publishedAt) {
                $providerLimited = true;

                continue;
            }

            if ($publishedAt->lessThan($cutoff)) {
                $crossedCutoff = true;

                break;
            }

            $publications[] = $this->publication($account, $row, $publishedAt);
        }

        return $this->result($publications, $response, $crossedCutoff, $providerLimited);
    }

    /**
     * @see https://developers.facebook.com/docs/graph-api/reference/pagepost/
     */
    public function find(SocialAccount $account, string $remoteId): ?DiscoveredPublication
    {
        $row = (array) $this->get(
            $account,
            config('trypost.platforms.facebook.graph_api')."/{$remoteId}",
            ['fields' => self::FIELDS.',from{id}'],
        )->json();
        $publishedAt = $this->publishedAt(data_get($row, 'created_time'));

        if ((string) data_get($row, 'from.id') !== (string) $account->platform_user_id) {
            return null;
        }

        return $publishedAt && filled(data_get($row, 'id')) ? $this->publication($account, $row, $publishedAt) : null;
    }

    /** @param array<string, mixed> $row */
    private function publication(SocialAccount $account, array $row, CarbonImmutable $publishedAt): DiscoveredPublication
    {
        $attachment = (array) data_get($row, 'attachments.data.0', []);
        $previewUrl = data_get($attachment, 'media.image.src');
        $permalink = data_get($row, 'permalink_url');

        $videoId = $this->isVideo($attachment) ? data_get($attachment, 'target.id') : null;
        $photoId = $this->isSinglePhotoPost($row, $attachment) ? data_get($attachment, 'target.id') : null;

        if (filled($videoId)) {
            $hydrated = $this->hydratePreview($account, (string) $videoId);
            $previewUrl = data_get($hydrated, 'picture') ?: $previewUrl;
            $permalink = $permalink ?: data_get($hydrated, 'permalink_url');
        }

        return new DiscoveredPublication(
            providerPostId: (string) data_get($row, 'id'),
            publishedAt: $publishedAt,
            contentType: $this->contentType($attachment),
            providerContentType: data_get($attachment, 'type') ?: data_get($attachment, 'media_type') ?: data_get($row, 'status_type'),
            permalink: $permalink,
            excerpt: data_get($row, 'message'),
            previewMetadata: $this->preview($previewUrl),
            providerMetadata: match (true) {
                filled($videoId) => [FacebookMediaKey::Video->value => (string) $videoId],
                filled($photoId) => [FacebookMediaKey::Photo->value => (string) $photoId],
                default => null,
            },
        );
    }

    /** @param array<string, mixed> $attachment */
    private function contentType(array $attachment): PublicationContentType
    {
        $mediaType = strtolower((string) data_get($attachment, 'media_type'));
        $type = strtolower((string) data_get($attachment, 'type'));
        $url = strtolower((string) data_get($attachment, 'url'));

        return match (true) {
            count((array) data_get($attachment, 'subattachments.data', [])) > 1 => PublicationContentType::Carousel,
            str_contains($type, 'reel'), str_contains($url, '/reel') => PublicationContentType::Reel,
            str_contains($mediaType, 'video'), str_contains($type, 'video') => PublicationContentType::Video,
            str_contains($mediaType, 'photo'), str_contains($mediaType, 'image') => PublicationContentType::Image,
            str_contains($type, 'share'), filled($url) => PublicationContentType::Link,
            $attachment === [] => PublicationContentType::Text,
            default => PublicationContentType::Unknown,
        };
    }

    /** @param array<string, mixed> $attachment */
    private function isVideo(array $attachment): bool
    {
        return in_array($this->contentType($attachment), [PublicationContentType::Video, PublicationContentType::Reel], true);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $attachment
     */
    private function isSinglePhotoPost(array $row, array $attachment): bool
    {
        return data_get($row, 'status_type') === 'added_photos'
            && $this->contentType($attachment) === PublicationContentType::Image
            && blank(data_get($attachment, 'subattachments.data'));
    }

    /** @return array<string, mixed> */
    private function hydratePreview(SocialAccount $account, string $videoId): array
    {
        try {
            return (array) $this->get(
                $account,
                config('trypost.platforms.facebook.graph_api')."/{$videoId}",
                ['fields' => 'picture,permalink_url'],
            )->json();
        } catch (Throwable) {
            return [];
        }
    }
}
