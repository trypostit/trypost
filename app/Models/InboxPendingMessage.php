<?php

declare(strict_types=1);

namespace App\Models;

use App\Dto\Inbox\IncomingMessage;
use App\Support\Inbox\PlatformIdHash;
use Database\Factories\InboxPendingMessageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A comment read before its post is in TryPost: it waits here, with what the
 * network sent, until ImportInboxPost imports the post and stores it.
 */
class InboxPendingMessage extends Model
{
    /** @use HasFactory<InboxPendingMessageFactory> */
    use HasFactory, HasUuids;

    /**
     * A comment whose post was not imported in this long is dropped: the
     * import gives up well before (ImportInboxPost::MAX_ATTEMPTS).
     */
    public const int KEEP_DAYS = 2;

    protected $fillable = [
        'social_account_id', 'platform_post_id', 'platform_post_hash', 'platform_message_hash', 'incoming_message', 'observed_at',
    ];

    protected function casts(): array
    {
        return [
            'incoming_message' => 'array',
            'observed_at' => 'datetime',
        ];
    }

    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }

    public function incomingMessage(): IncomingMessage
    {
        return IncomingMessage::fromArray((array) $this->incoming_message);
    }

    protected function platformPostId(): Attribute
    {
        return Attribute::make(set: fn (string $platformPostId): array => [
            'platform_post_id' => $platformPostId,
            'platform_post_hash' => PlatformIdHash::of($platformPostId),
        ]);
    }

    /** @param Builder<self> $query */
    public function scopeKept(Builder $query): Builder
    {
        return $query->where('created_at', '>=', now()->subDays(self::KEEP_DAYS));
    }

    /** @param Builder<self> $query */
    public function scopeExpired(Builder $query): Builder
    {
        return $query->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }

    /** @param Builder<self> $query */
    public function scopeForPost(Builder $query, string $socialAccountId, string $platformPostId): Builder
    {
        return $query->where('social_account_id', $socialAccountId)->where('platform_post_hash', PlatformIdHash::of($platformPostId));
    }

    /** @param Builder<self> $query */
    public function scopeWherePlatformMessageId(Builder $query, string $platformMessageId): Builder
    {
        return $query->where('platform_message_hash', PlatformIdHash::of($platformMessageId));
    }

    /**
     * @param  Builder<self>  $query
     * @param  list<string>  $platformMessageIds
     */
    public function scopeWherePlatformMessageIds(Builder $query, array $platformMessageIds): Builder
    {
        return $query->whereIn('platform_message_hash', PlatformIdHash::ofEach($platformMessageIds));
    }
}
