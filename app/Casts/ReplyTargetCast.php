<?php

declare(strict_types=1);

namespace App\Casts;

use App\Dto\Inbox\ReplyTarget\ReplyTarget;
use App\Dto\Inbox\ReplyTarget\ReplyTargetNetwork;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * @implements CastsAttributes<ReplyTarget|null, ReplyTarget|null>
 */
class ReplyTargetCast implements CastsAttributes
{
    /** @param array<string, mixed> $attributes */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?ReplyTarget
    {
        if (blank($value)) {
            return null;
        }

        return ReplyTargetNetwork::targetFrom((array) json_decode((string) $value, true));
    }

    /** @param array<string, mixed> $attributes */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if (blank($value)) {
            return null;
        }

        if (! $value instanceof ReplyTarget) {
            throw new InvalidArgumentException("The {$key} attribute takes a ReplyTarget.");
        }

        return json_encode($value->toArray(), JSON_THROW_ON_ERROR);
    }
}
