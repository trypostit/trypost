<?php

declare(strict_types=1);

namespace App\Services\Analytics\Collectors\Metrics;

use App\Dto\Analytics\PublicationMetricObservation;
use App\Enums\Analytics\MetricKey;
use App\Enums\SocialAccount\GatedFeature;
use App\Enums\Wallet\Operation;
use App\Enums\X\ProblemType;
use App\Exceptions\Analytics\AnalyticsCollectionException;
use App\Models\AnalyticsPublication;
use App\Models\SocialAccount;
use App\Services\Analytics\Collectors\Concerns\ChargesXReads;
use App\Support\Social\XPoll;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;

class XPublicationMetricsCollector extends AbstractPublicationMetricsCollector
{
    use ChargesXReads;

    public function collect(AnalyticsPublication $publication, CarbonImmutable $date): PublicationMetricObservation
    {
        $account = $this->account($publication);
        AnalyticsCollectionException::unlessPermitted($account, GatedFeature::PostInsights);
        $fields = ['public_metrics'];

        if ($publication->provider_published_at->greaterThan(CarbonImmutable::now('UTC')->subDays(30))) {
            $fields[] = 'non_public_metrics';
        }

        [$tweet, $poll, $threadPolls] = $this->read($account, $publication, $fields);

        if (! is_array($tweet)) {
            throw AnalyticsCollectionException::malformed('X post response lacks data.');
        }

        $public = (array) data_get($tweet, 'public_metrics', []);
        $private = (array) data_get($tweet, 'non_public_metrics', []);

        return $this->observation($date, $this->withEngagements($this->present([
            $this->count(MetricKey::Impressions, $public, 'impression_count') ?? $this->count(MetricKey::Impressions, $private, 'impression_count'),
            $this->count(MetricKey::Reactions, $public, 'like_count'),
            $this->count(MetricKey::Comments, $public, 'reply_count'),
            $this->count(MetricKey::Shares, $public, 'retweet_count'),
            $this->count(MetricKey::Quotes, $public, 'quote_count'),
            $this->count(MetricKey::Bookmarks, $public, 'bookmark_count'),
            $this->count(MetricKey::LinkClicks, $private, 'url_link_clicks'),
        ])), $this->pollMetadata(XPoll::metadataFrom($poll), $threadPolls));
    }

    /**
     * The post's tweet, its poll and its reply polls: a post whose thread has
     * no poll is read alone, otherwise with its reply polls in one lookup.
     *
     * @param  list<string>  $fields
     * @return array{0: mixed, 1: mixed, 2: list<array<string, mixed>>}
     */
    private function read(SocialAccount $account, AnalyticsPublication $publication, array $fields): array
    {
        $replyPolls = $this->replyPollIds($publication);

        if (blank($replyPolls)) {
            return $this->readPost($account, $publication, $fields);
        }

        return $this->readThread($account, $publication, $replyPolls, $fields);
    }

    /**
     * One post: its tweet and its poll.
     *
     * @param  list<string>  $fields
     * @return array{0: mixed, 1: mixed, 2: list<array<string, mixed>>}
     */
    private function readPost(SocialAccount $account, AnalyticsPublication $publication, array $fields): array
    {
        $id = $publication->remote_id;
        $response = $this->chargedRead(
            $account,
            Operation::XPostRead,
            endpoint: 'GET /2/tweets/:id',
            read: fn (): Response => $this->fetchPost($account, $id, $fields),
            returnedQuantity: $this->returnedOneResource(...),
            chargeable: $publication,
        );

        return [$this->postTweet($response, $id, $response->json('data')), $response->json('includes.polls.0'), []];
    }

    /**
     * The post and its reply polls in one lookup: the post's tweet and poll,
     * and each reply poll's result with its reply position.
     *
     * @param  array<int, string>  $replyPolls  tweet ids keyed by reply position
     * @param  list<string>  $fields
     * @return array{0: mixed, 1: mixed, 2: list<array<string, mixed>>}
     */
    private function readThread(SocialAccount $account, AnalyticsPublication $publication, array $replyPolls, array $fields): array
    {
        $id = $publication->remote_id;
        $ids = [$id, ...$replyPolls];
        $response = $this->chargedRead(
            $account,
            Operation::XPostRead,
            endpoint: 'GET /2/tweets',
            read: fn (): Response => $this->fetchPosts($account, $ids, $fields),
            returnedQuantity: fn (Response $response): int => $response->collect('data')->keyBy('id')->count(),
            quantity: count($ids),
            chargeable: $publication,
        );
        $tweets = $response->collect('data')->keyBy('id');
        $polls = $response->collect('includes.polls')->keyBy('id');
        $pollOf = fn (mixed $tweet): mixed => $polls->get((string) data_get($tweet, 'attachments.poll_ids.0'));
        $threadPolls = $this->threadPolls($replyPolls, fn (string $replyId): mixed => $pollOf($tweets->get($replyId)), XPoll::class);

        $tweet = $this->postTweet($response, $id, $tweets->get($id));

        return [$tweet, $pollOf($tweet), $threadPolls];
    }

    /**
     * The post's tweet from a lookup. X leaves a deleted post out of `data` and names it
     * in `errors` with {@see ProblemType::ResourceNotFound}, in a 200; a token that lost
     * access gets 401/403 or {@see ProblemType::NotAuthorizedForResource} instead, so that
     * problem alone confirms the deletion, with no extra request.
     */
    private function postTweet(Response $response, string $id, mixed $tweet): mixed
    {
        if (blank($tweet) && $response->collect('errors')->contains(fn (array $error): bool => $this->namesDeletedPost($error, $id))) {
            throw AnalyticsCollectionException::deletedOnNetwork('X no longer returns this post.');
        }

        return $tweet;
    }

    /**
     * @param  array<string, mixed>  $error
     */
    private function namesDeletedPost(array $error, string $id): bool
    {
        return ProblemType::of($error) === ProblemType::ResourceNotFound
            && data_get($error, 'resource_type') === 'tweet'
            && data_get($error, 'resource_id') === $id;
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, string>
     */
    /**
     * @param  list<string>  $fields
     */
    private function fetchPost(SocialAccount $account, string $id, array $fields): Response
    {
        return $this->get($account, config('trypost.platforms.x.api')."/tweets/{$id}", $this->lookupParameters($fields));
    }

    /**
     * @param  list<string>  $ids
     * @param  list<string>  $fields
     */
    private function fetchPosts(SocialAccount $account, array $ids, array $fields): Response
    {
        return $this->get($account, config('trypost.platforms.x.api').'/tweets', [
            ...$this->lookupParameters([...$fields, 'attachments']),
            'ids' => Arr::join($ids, ','),
        ]);
    }

    private function lookupParameters(array $fields): array
    {
        return [
            'tweet.fields' => Arr::join($fields, ','),
            'expansions' => 'attachments.poll_ids',
            'poll.fields' => XPoll::LOOKUP_FIELDS,
        ];
    }
}
