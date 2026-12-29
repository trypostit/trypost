<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use App\Dto\Analytics\DiscoveredPublication;
use App\Dto\Inbox\ReplyTarget\ReplyTarget;
use App\Dto\Inbox\ReplyTarget\ReplyTargetNetwork;
use Carbon\CarbonImmutable;

final readonly class IncomingSubject
{
    /**
     * @param  list<IncomingMedia>  $media
     */
    private function __construct(
        public string $platformId,
        public ?string $text,
        public array $media,
        public ?string $url,
        public ?CarbonImmutable $publishedAt,
        public ?string $remoteId,
        public ?ReplyTarget $replyTarget,
        public ?IncomingParticipant $participant,
        public ?DiscoveredPublication $publication,
    ) {}

    /**
     * A conversation already stored, or one whose post is not read: only its
     * id, so the stored copy is kept.
     */
    public static function named(string $platformId): self
    {
        return new self($platformId, null, [], null, null, null, null, null, null);
    }

    public static function channelPostId(string $postId): self
    {
        return new self($postId, null, [], null, null, $postId, null, null, null);
    }

    /** @param list<IncomingMedia> $media */
    public static function channelPost(string $platformId, ?string $text, array $media, ?string $url, ?CarbonImmutable $publishedAt, string $remoteId): self
    {
        return new self($platformId, $text, $media, $url, $publishedAt, $remoteId, null, null, null);
    }

    public static function channelPublication(DiscoveredPublication $publication): self
    {
        return new self(
            platformId: $publication->providerPostId,
            text: $publication->excerpt,
            media: IncomingMedia::imageIfFilled(data_get($publication->previewMetadata, 'thumbnail_url')),
            url: $publication->permalink,
            publishedAt: $publication->publishedAt,
            remoteId: $publication->providerPostId,
            replyTarget: null,
            participant: null,
            publication: $publication,
        );
    }

    /** @param list<IncomingMedia> $media */
    public static function post(string $platformId, ?string $text, array $media, ?string $url, ?CarbonImmutable $publishedAt, IncomingParticipant $author): self
    {
        return new self($platformId, $text, $media, $url, $publishedAt, null, null, $author, null);
    }

    /**
     * Someone else's post known only by its id and author: the read that
     * names it does not bring it.
     */
    public static function unreadPost(string $platformId, IncomingParticipant $author): self
    {
        return new self($platformId, null, [], null, null, null, null, $author, null);
    }

    public static function directConversation(string $platformId, IncomingParticipant $participant, ?string $url): self
    {
        return new self($platformId, null, [], $url, null, null, null, $participant, null);
    }

    public function withReplyTarget(ReplyTarget $replyTarget): self
    {
        return new self(...[...get_object_vars($this), 'replyTarget' => $replyTarget]);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'platform_id' => $this->platformId,
            'text' => $this->text,
            'media' => IncomingMedia::listToArray($this->media),
            'url' => $this->url,
            'published_at' => $this->publishedAt?->toIso8601String(),
            'remote_id' => $this->remoteId,
            'reply_target' => $this->replyTarget?->toArray(),
            'participant' => $this->participant?->toArray(),
            'publication' => $this->publication?->toArray(),
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            platformId: (string) data_get($data, 'platform_id'),
            text: data_get($data, 'text'),
            media: IncomingMedia::listFromArray((array) data_get($data, 'media', [])),
            url: data_get($data, 'url'),
            publishedAt: transform(data_get($data, 'published_at'), fn (string $at): CarbonImmutable => CarbonImmutable::parse($at)),
            remoteId: data_get($data, 'remote_id'),
            replyTarget: ReplyTargetNetwork::targetFrom((array) data_get($data, 'reply_target', [])),
            participant: transform(data_get($data, 'participant'), fn (array $participant): IncomingParticipant => IncomingParticipant::fromArray($participant)),
            publication: transform(data_get($data, 'publication'), fn (array $publication): DiscoveredPublication => DiscoveredPublication::fromArray($publication)),
        );
    }
}
