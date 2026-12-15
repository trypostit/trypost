<?php

declare(strict_types=1);

namespace App\Services\Analytics\Collectors\Publications;

use App\Actions\Wallet\ChargeWallet;
use App\Dto\Analytics\DiscoveredPublication;
use App\Dto\Analytics\PublicationPage;
use App\Enums\Analytics\PublicationContentType;
use App\Enums\SocialAccount\GatedFeature;
use App\Enums\Wallet\Operation;
use App\Models\SocialAccount;
use App\Services\Analytics\Collectors\Concerns\ChargesXReads;
use App\Support\ChannelPermissions;
use App\Support\Social\XPoll;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

class XPublicationCollector extends AbstractPublicationHistoryCollector
{
    use ChargesXReads;

    private const PAGE_SIZE = 100;

    public const int MIN_PAGE_SIZE = 5;

    public static function backfillPageSize(int $readsSoFar): int
    {
        $remaining = config()->integer('trypost.analytics.x_backfill_limit') - $readsSoFar;
        if ($remaining < self::MIN_PAGE_SIZE) {
            return 0;
        }

        return min($remaining, self::PAGE_SIZE);
    }

    public function page(SocialAccount $account, ?string $cursor, CarbonImmutable $cutoff): PublicationPage
    {
        return $this->pageOfSize($account, $cursor, $cutoff, self::PAGE_SIZE);
    }

    public function pageOfSize(
        SocialAccount $account,
        ?string $cursor,
        CarbonImmutable $cutoff,
        int $pageSize,
        ?CarbonImmutable $publishedBefore = null,
    ): PublicationPage {
        if (! ChannelPermissions::permits($account, GatedFeature::PostHistory)) {
            return PublicationPage::scopeMissing();
        }

        $pageSize = $this->affordablePageSize($account, $pageSize);
        $response = $this->chargedRead(
            $account,
            Operation::XPostRead,
            read: fn (): Response => $this->fetchTimeline($account, $cursor, $cutoff, $pageSize, $publishedBefore),
            returnedQuantity: fn (Response $response): int => $response->collect('data')->count(),
            quantity: $pageSize,
        );
        $rows = $response->collect('data');
        $polls = $response->collect('includes.polls')->keyBy('id');
        $media = collect((array) $response->json('includes.media', []))->keyBy('media_key');
        $publications = [];
        $crossedCutoff = false;
        $providerLimited = false;

        foreach ($rows as $row) {
            $publishedAt = $this->publishedAt(data_get($row, 'created_at'));

            if ($publishedAt?->lessThan($cutoff)) {
                $crossedCutoff = true;

                break;
            }

            if (! $publishedAt) {
                $providerLimited = true;

                continue;
            }

            if (collect((array) data_get($row, 'referenced_tweets', []))->contains('type', 'replied_to')) {
                continue;
            }

            $attachedMedia = collect((array) data_get($row, 'attachments.media_keys', []))
                ->map(fn (mixed $key) => $media->get((string) $key))
                ->filter(fn (mixed $item): bool => is_array($item))
                ->values();
            $types = $attachedMedia->pluck('type')->filter()->unique()->values();
            $postId = (string) data_get($row, 'id');
            $preview = $attachedMedia->first(
                fn (array $item): bool => filled(data_get($item, 'preview_image_url')) || filled(data_get($item, 'url')),
            );

            $poll = XPoll::resultOf($polls->get((string) data_get($row, 'attachments.poll_ids.0')));

            $publications[] = new DiscoveredPublication(
                providerPostId: $postId,
                publishedAt: $publishedAt,
                contentType: $this->contentType($types->all(), $attachedMedia->count(), filled($poll)),
                providerContentType: $types->implode(','),
                permalink: filled($account->username) ? "https://x.com/{$account->username}/status/{$postId}" : null,
                excerpt: data_get($row, 'note_tweet.text') ?: data_get($row, 'text'),
                previewMetadata: is_array($preview)
                    ? ['thumbnail_url' => data_get($preview, 'preview_image_url') ?: data_get($preview, 'url')]
                    : null,
                providerMetadata: $this->providerMetadata($attachedMedia, $poll),
            );
        }

        $nextCursor = $response->json('meta.next_token');
        if ($crossedCutoff || blank($nextCursor)) {
            $nextCursor = null;
        }

        return new PublicationPage(
            $publications,
            $nextCursor,
            blank($nextCursor),
            $providerLimited,
            providerRowCount: $rows->count(),
        );
    }

    private function fetchTimeline(
        SocialAccount $account,
        ?string $cursor,
        CarbonImmutable $cutoff,
        int $pageSize,
        ?CarbonImmutable $publishedBefore,
    ): Response {
        return $this->get($account, config('trypost.platforms.x.api')."/users/{$account->platform_user_id}/tweets", [
            'max_results' => $pageSize,
            'start_time' => $cutoff->toIso8601ZuluString(),
            'end_time' => $publishedBefore?->toIso8601ZuluString(),
            'pagination_token' => $cursor,
            'exclude' => 'retweets,replies',
            'tweet.fields' => 'created_at,attachments,note_tweet,referenced_tweets',
            'expansions' => 'attachments.media_keys,attachments.poll_ids',
            'media.fields' => 'media_key,type,preview_image_url,url,variants',
            'poll.fields' => XPoll::LOOKUP_FIELDS,
        ]);
    }

    /**
     * The largest page, in steps of the smallest one X serves, the wallet
     * covers; a wallet that covers none keeps the smallest, which the charge refuses.
     */
    private function affordablePageSize(SocialAccount $account, int $pageSize): int
    {
        $affordablePosts = app(ChargeWallet::class)->affordableQuantity($account->workspace->account, Operation::XPostRead, $pageSize);

        if ($affordablePosts >= $pageSize) {
            return $pageSize;
        }

        return max(self::MIN_PAGE_SIZE, intdiv($affordablePosts, self::MIN_PAGE_SIZE) * self::MIN_PAGE_SIZE);
    }

    /**
     * What discovery keeps of a post: its media and its poll's result.
     *
     * @param  Collection<int, array<string, mixed>>  $media
     * @param  array<string, mixed>|null  $poll
     * @return array<string, mixed>|null
     */
    private function providerMetadata(Collection $media, ?array $poll): ?array
    {
        $metadata = collect([
            'media' => $media->map(fn (array $item): array => Arr::whereNotNull(Arr::only($item, ['type', 'url', 'variants'])))->all(),
            'poll' => $poll,
        ])->filter(fn (mixed $value): bool => filled($value));

        return $metadata->isNotEmpty() ? $metadata->all() : null;
    }

    /** @param list<mixed> $types */
    private function contentType(array $types, int $mediaCount, bool $hasPoll): PublicationContentType
    {
        if ($hasPoll) {
            return PublicationContentType::Poll;
        }

        if (in_array('video', $types, true) || in_array('animated_gif', $types, true)) {
            return PublicationContentType::Video;
        }

        if ($mediaCount > 1) {
            return PublicationContentType::Carousel;
        }

        return in_array('photo', $types, true) ? PublicationContentType::Image : PublicationContentType::Text;
    }
}
