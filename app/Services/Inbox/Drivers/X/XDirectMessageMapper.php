<?php

declare(strict_types=1);

namespace App\Services\Inbox\Drivers\X;

use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\IncomingSubject;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\MessageDirection;
use App\Models\SocialAccount;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final readonly class XDirectMessageMapper
{
    private const int ONE_TO_ONE_PARTICIPANTS = 2;

    /**
     * @param  Collection<string, array<string, mixed>>  $users
     * @param  Collection<string, array<string, mixed>>  $media
     */
    private function __construct(
        private SocialAccount $account,
        private Collection $users,
        private Collection $media,
    ) {}

    /** @param list<Response> $responses */
    public static function fromResponses(SocialAccount $account, array $responses): self
    {
        $responses = collect($responses);

        return new self(
            $account,
            $responses->flatMap(fn (Response $response): array => (array) $response->json('includes.users', []))->keyBy('id'),
            $responses->flatMap(fn (Response $response): array => (array) $response->json('includes.media', []))->keyBy('media_key'),
        );
    }

    /**
     * X names a 1:1 conversation by its two user ids joined by a dash and a
     * group by a plain id, and lists participants on some events only.
     *
     * @param  array<string, mixed>  $event
     */
    public function isOneToOne(array $event): bool
    {
        $pair = Str::of((string) data_get($event, 'dm_conversation_id'))->explode('-');

        if ($pair->count() !== self::ONE_TO_ONE_PARTICIPANTS || $pair->contains(fn (string $id): bool => blank($id))) {
            return false;
        }

        if (! $pair->contains((string) $this->account->platform_user_id)) {
            return false;
        }

        return collect(data_get($event, 'participant_ids', []))->count() <= self::ONE_TO_ONE_PARTICIPANTS;
    }

    /** @param array<string, mixed> $event */
    public function message(array $event): IncomingMessage
    {
        $senderId = (string) data_get($event, 'sender_id');
        $sender = $this->user($senderId);
        $participant = $this->user($this->participantId($event));

        return new IncomingMessage(
            kind: ConversationKind::DirectMessage,
            subject: new IncomingSubject(
                platformId: (string) data_get($event, 'dm_conversation_id'),
                text: null,
                media: [],
                url: null,
                publishedAt: null,
                remoteId: null,
                participantName: data_get($participant, 'name'),
                participantUsername: data_get($participant, 'username'),
                participantAvatarUrl: data_get($participant, 'profile_image_url'),
            ),
            platformMessageId: (string) data_get($event, 'id'),
            platformParentId: null,
            direction: $senderId === $this->account->platform_user_id ? MessageDirection::Outbound : MessageDirection::Inbound,
            authorPlatformId: $senderId,
            authorName: data_get($sender, 'name'),
            authorUsername: data_get($sender, 'username'),
            authorAvatarUrl: data_get($sender, 'profile_image_url'),
            body: (string) data_get($event, 'text'),
            media: $this->mediaOf($event),
            platformUrl: null,
            platformCreatedAt: CarbonImmutable::parse((string) data_get($event, 'created_at')),
        );
    }

    /** @param array<string, mixed> $event */
    private function participantId(array $event): string
    {
        $channelId = (string) $this->account->platform_user_id;
        $listed = self::otherThan(collect((array) data_get($event, 'participant_ids', [])), $channelId);

        if (filled($listed)) {
            return $listed;
        }

        return self::otherParticipant((string) data_get($event, 'dm_conversation_id'), $channelId) ?? (string) data_get($event, 'sender_id');
    }

    /** X names a 1:1 conversation by its two user ids joined by a dash. */
    public static function otherParticipant(string $conversationId, string $channelId): ?string
    {
        return self::otherThan(Str::of($conversationId)->explode('-'), $channelId);
    }

    /** @param Collection<int, mixed> $ids */
    private static function otherThan(Collection $ids, string $channelId): ?string
    {
        return $ids
            ->map(fn (mixed $id): string => (string) $id)
            ->first(fn (string $id): bool => filled($id) && $id !== $channelId);
    }

    /** @return array<string, mixed> */
    private function user(string $id): array
    {
        return (array) $this->users->get($id, []);
    }

    /**
     * @param  array<string, mixed>  $event
     * @return list<array{type: string, url: string, thumbnail_url?: string|null}>
     */
    private function mediaOf(array $event): array
    {
        return XMentionMapper::mediaItems($event, $this->media);
    }
}
