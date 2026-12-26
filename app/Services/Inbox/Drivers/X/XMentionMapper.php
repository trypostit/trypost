<?php

declare(strict_types=1);

namespace App\Services\Inbox\Drivers\X;

use App\Dto\Analytics\DiscoveredPublication;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\IncomingSubject;
use App\Enums\Analytics\PublicationContentType;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\MessageDirection;
use App\Models\SocialAccount;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

final readonly class XMentionMapper
{
    /**
     * @param  Collection<int, array<string, mixed>>  $tweets
     * @param  Collection<string, array<string, mixed>>  $users
     * @param  Collection<string, array<string, mixed>>  $media
     */
    private function __construct(
        private SocialAccount $account,
        public Collection $tweets,
        private Collection $users,
        private Collection $media,
    ) {}

    /** @param list<Response> $responses */
    public static function fromResponses(SocialAccount $account, array $responses, CarbonImmutable $floor): self
    {
        return new self(
            $account,
            collect($responses)
                ->flatMap(fn (Response $response): array => (array) $response->json('data', []))
                ->reject(self::isRetweet(...))
                ->reject(fn (array $tweet): bool => self::isOlderThan($tweet, $floor))
                ->values(),
            XIncludes::users($responses),
            XIncludes::media($responses),
        );
    }

    /**
     * The mentions read cannot leave retweets out (X refuses `exclude`
     * there), so they are dropped here; X still bills them.
     *
     * @param  array<string, mixed>  $tweet
     */
    private static function isRetweet(array $tweet): bool
    {
        return collect((array) data_get($tweet, 'referenced_tweets', []))->contains('type', 'retweeted');
    }

    /** @param array<string, mixed> $tweet */
    public static function isOlderThan(array $tweet, CarbonImmutable $floor): bool
    {
        return CarbonImmutable::parse((string) data_get($tweet, 'created_at'))->lt($floor);
    }

    /** @param array<string, mixed> $tweet */
    public static function isRoot(array $tweet): bool
    {
        return self::conversationId($tweet) === (string) data_get($tweet, 'id');
    }

    /** @param array<string, mixed> $tweet */
    public static function conversationId(array $tweet): string
    {
        return (string) data_get($tweet, 'conversation_id');
    }

    /** @param array<string, mixed> $tweet */
    public static function repliedTo(array $tweet): ?string
    {
        $parent = collect((array) data_get($tweet, 'referenced_tweets', []))->firstWhere('type', 'replied_to');

        return transform(data_get($parent, 'id'), fn (mixed $id): string => (string) $id);
    }

    /** @param array<string, mixed> $tweet */
    public function comment(array $tweet, ?DiscoveredPublication $root): IncomingMessage
    {
        $conversationId = self::conversationId($tweet);

        return $this->message($tweet, ConversationKind::Comment, $this->rootSubject($conversationId, $root), $this->commentParent($tweet, $conversationId));
    }

    /** @param array<string, mixed> $tweet */
    private function commentParent(array $tweet, string $conversationId): ?string
    {
        $parentId = self::repliedTo($tweet);

        if ($parentId === $conversationId) {
            return null;
        }

        return $parentId;
    }

    /** @param array<string, mixed> $tweet */
    public function mention(array $tweet): IncomingMessage
    {
        $author = $this->author($tweet);

        $subject = new IncomingSubject(
            platformId: (string) data_get($tweet, 'id'),
            text: (string) data_get($tweet, 'text'),
            media: XMedia::items($tweet, $this->media),
            url: $this->url($tweet),
            publishedAt: CarbonImmutable::parse((string) data_get($tweet, 'created_at')),
            remoteId: null,
            participantName: data_get($author, 'name'),
            participantUsername: data_get($author, 'username'),
            participantAvatarUrl: data_get($author, 'profile_image_url'),
        );

        return $this->message($tweet, ConversationKind::Mention, $subject, self::repliedTo($tweet));
    }

    /**
     * @param  array<string, mixed>  $tweet
     * @param  Collection<string, array<string, mixed>>  $media
     */
    public function publication(array $tweet, Collection $media): DiscoveredPublication
    {
        $id = (string) data_get($tweet, 'id');

        return new DiscoveredPublication(
            providerPostId: $id,
            publishedAt: CarbonImmutable::parse((string) data_get($tweet, 'created_at')),
            contentType: PublicationContentType::Unknown,
            permalink: self::statusUrl((string) $this->account->username, $id),
            excerpt: data_get($tweet, 'text'),
            previewMetadata: self::previewMetadata(data_get(Arr::first(XMedia::items($tweet, $media)), 'url')),
            contentTypeReported: false,
        );
    }

    /** @return array{thumbnail_url: string}|null */
    private static function previewMetadata(?string $thumbnail): ?array
    {
        if (blank($thumbnail)) {
            return null;
        }

        return ['thumbnail_url' => $thumbnail];
    }

    private function rootSubject(string $conversationId, ?DiscoveredPublication $root): IncomingSubject
    {
        return new IncomingSubject(
            platformId: $conversationId,
            text: $root?->excerpt,
            media: self::rootMedia($root),
            url: $root?->permalink,
            publishedAt: $root?->publishedAt,
            remoteId: $conversationId,
            publication: $root,
        );
    }

    /** @return list<array{type: string, url: string}> */
    private static function rootMedia(?DiscoveredPublication $root): array
    {
        $thumbnail = data_get($root?->previewMetadata, 'thumbnail_url');

        if (blank($thumbnail)) {
            return [];
        }

        return [['type' => 'image', 'url' => (string) $thumbnail]];
    }

    /** @param array<string, mixed> $tweet */
    private function message(array $tweet, ConversationKind $kind, IncomingSubject $subject, ?string $parentId): IncomingMessage
    {
        $author = $this->author($tweet);
        $authorId = (string) data_get($tweet, 'author_id');

        return new IncomingMessage(
            kind: $kind,
            subject: $subject,
            platformMessageId: (string) data_get($tweet, 'id'),
            platformParentId: $parentId,
            direction: $authorId === $this->account->platform_user_id ? MessageDirection::Outbound : MessageDirection::Inbound,
            authorPlatformId: $authorId,
            authorName: data_get($author, 'name'),
            authorUsername: data_get($author, 'username'),
            authorAvatarUrl: data_get($author, 'profile_image_url'),
            body: (string) data_get($tweet, 'text'),
            media: XMedia::items($tweet, $this->media),
            platformUrl: $this->url($tweet),
            platformCreatedAt: CarbonImmutable::parse((string) data_get($tweet, 'created_at')),
        );
    }

    /**
     * @param  array<string, mixed>  $tweet
     * @return array<string, mixed>
     */
    private function author(array $tweet): array
    {
        return (array) $this->users->get((string) data_get($tweet, 'author_id'), []);
    }

    /** @param array<string, mixed> $tweet */
    private function url(array $tweet): ?string
    {
        $username = data_get($this->author($tweet), 'username');

        if (blank($username)) {
            return null;
        }

        return self::statusUrl((string) $username, (string) data_get($tweet, 'id'));
    }

    public static function statusUrl(string $username, string $id): string
    {
        return config('trypost.platforms.x.web')."/{$username}/status/{$id}";
    }
}
