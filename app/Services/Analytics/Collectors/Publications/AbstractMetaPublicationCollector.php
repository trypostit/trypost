<?php

declare(strict_types=1);

namespace App\Services\Analytics\Collectors\Publications;

use App\Dto\Analytics\DiscoveredPublication;
use App\Dto\Analytics\PublicationPage;
use App\Enums\Analytics\CollectionError;
use App\Exceptions\Analytics\AnalyticsCollectionException;
use App\Models\SocialAccount;
use App\Support\Analytics\AnalyticsAccessToken;
use App\Support\Analytics\InvalidPublicationCursor;
use App\Support\Analytics\MetaAnalyticsResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

abstract class AbstractMetaPublicationCollector extends AbstractPublicationHistoryCollector
{
    /**
     * @param  array<string, mixed>  $query
     */
    protected function get(SocialAccount $account, string $url, array $query = [], bool $authenticated = true): Response
    {
        $response = Http::acceptJson()
            ->withToken(AnalyticsAccessToken::for($account))
            ->timeout(120)
            ->get($url, self::queryParameters($query));

        if (filled(data_get($query, 'after')) && InvalidPublicationCursor::matches($response)) {
            throw new AnalyticsCollectionException(CollectionError::InvalidCursor, 'publication history cursor expired');
        }

        return MetaAnalyticsResponse::successful($response, 'publication history collection');
    }

    /**
     * @param  list<DiscoveredPublication>  $publications
     */
    protected function result(
        array $publications,
        Response $response,
        bool $crossedCutoff,
        bool $providerLimited = false,
    ): PublicationPage {
        $nextCursor = data_get($response->json(), 'paging.next')
            ? data_get($response->json(), 'paging.cursors.after')
            : null;

        return new PublicationPage(
            publications: $publications,
            nextCursor: $crossedCutoff ? null : (is_string($nextCursor) ? $nextCursor : null),
            providerExhausted: $crossedCutoff || ! is_string($nextCursor),
            providerLimited: $providerLimited,
        );
    }

    protected function publishedAt(mixed $value, bool $timestamp = false): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string, string>|null */
    protected function preview(?string $url): ?array
    {
        return filled($url) ? ['thumbnail_url' => $url] : null;
    }
}
