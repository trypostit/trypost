<?php

declare(strict_types=1);

namespace App\Dto\Inbox\ReplyTarget;

/**
 * A Mastodon reply keeps its parent's visibility and content warning.
 */
final readonly class MastodonReplyTarget implements ReplyTarget
{
    public function __construct(public ?string $visibility, public ?string $spoilerText = null) {}

    public function network(): ReplyTargetNetwork
    {
        return ReplyTargetNetwork::Mastodon;
    }

    /** @return array{network: string, visibility: ?string, spoiler_text: ?string} */
    public function toArray(): array
    {
        return ['network' => $this->network()->value, 'visibility' => $this->visibility, 'spoiler_text' => $this->spoilerText];
    }

    /**
     * A status as Mastodon answers it, or a target as toArray() wrote it:
     * both name the fields `visibility` and `spoiler_text`.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(self::filledString(data_get($data, 'visibility')), self::filledString(data_get($data, 'spoiler_text')));
    }

    /**
     * A decoded status may hold anything where a string is expected.
     */
    private static function filledString(mixed $value): ?string
    {
        if (! is_string($value) || blank($value)) {
            return null;
        }

        return $value;
    }
}
