<?php

declare(strict_types=1);

namespace App\Services\Analytics\Collectors\Publications;

use App\Dto\Analytics\DiscoveredPublication;
use App\Dto\Analytics\PublicationPage;
use App\Enums\Analytics\PublicationContentType;
use App\Enums\SocialAccount\GatedFeature;
use App\Models\SocialAccount;
use App\Support\ChannelPermissions;
use App\Support\Social\ThreadsPoll;
use Carbon\CarbonImmutable;

class ThreadsPublicationCollector extends AbstractMetaPublicationCollector implements FindsPublication
{
    private const PAGE_SIZE = 50;

    private const FIELDS = 'id,media_product_type,media_type,media_url,permalink,text,timestamp,thumbnail_url,is_quote_post,'.ThreadsPoll::LOOKUP_FIELDS;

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
            config('trypost.platforms.threads.graph_api')."/{$account->platform_user_id}/threads",
            ['fields' => self::FIELDS, 'limit' => self::PAGE_SIZE, 'after' => $cursor],
        );
        $publications = [];
        $crossedCutoff = false;
        $providerLimited = false;

        foreach ((array) $response->json('data', []) as $row) {
            $publishedAt = $this->publishedAt(data_get($row, 'timestamp'));

            if (! $publishedAt) {
                $providerLimited = true;

                continue;
            }

            if ($publishedAt->lessThan($cutoff)) {
                $crossedCutoff = true;

                break;
            }

            $publications[] = $this->publication($row, $publishedAt);
        }

        return $this->result($publications, $response, $crossedCutoff, $providerLimited);
    }

    /**
     * @see https://developers.facebook.com/docs/threads/threads-media
     */
    public function find(SocialAccount $account, string $remoteId): ?DiscoveredPublication
    {
        $row = (array) $this->get(
            $account,
            config('trypost.platforms.threads.graph_api')."/{$remoteId}",
            ['fields' => self::FIELDS],
        )->json();
        $publishedAt = $this->publishedAt(data_get($row, 'timestamp'));

        if (blank($publishedAt)) {
            return null;
        }

        if (blank(data_get($row, 'id'))) {
            return null;
        }

        return $this->publication($row, $publishedAt);
    }

    /** @param array<string, mixed> $row */
    private function publication(array $row, CarbonImmutable $publishedAt): DiscoveredPublication
    {
        return new DiscoveredPublication(
            providerPostId: (string) data_get($row, 'id'),
            publishedAt: $publishedAt,
            contentType: $this->contentType($row),
            providerContentType: $this->providerContentType($row),
            permalink: data_get($row, 'permalink'),
            excerpt: data_get($row, 'text'),
            previewMetadata: $this->preview($this->previewUrl($row)),
            providerMetadata: [
                'is_quote_post' => (bool) data_get($row, 'is_quote_post', false),
                ...ThreadsPoll::metadataFrom(data_get($row, 'poll_attachment')),
            ],
        );
    }

    /** @param array<string, mixed> $row */
    private function providerContentType(array $row): ?string
    {
        if (filled(data_get($row, 'media_product_type'))) {
            return data_get($row, 'media_product_type');
        }

        return data_get($row, 'media_type');
    }

    /** @param array<string, mixed> $row */
    private function previewUrl(array $row): ?string
    {
        if (filled(data_get($row, 'thumbnail_url'))) {
            return data_get($row, 'thumbnail_url');
        }

        return data_get($row, 'media_url');
    }

    /** @param array<string, mixed> $row */
    private function contentType(array $row): PublicationContentType
    {
        if (filled(data_get($row, 'poll_attachment'))) {
            return PublicationContentType::Poll;
        }

        return match (strtoupper((string) data_get($row, 'media_type'))) {
            'VIDEO' => PublicationContentType::Video,
            'IMAGE' => PublicationContentType::Image,
            'CAROUSEL_ALBUM' => PublicationContentType::Carousel,
            default => PublicationContentType::Text,
        };
    }
}
