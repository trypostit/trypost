<?php

declare(strict_types=1);

namespace App\Services\Inbox\Drivers\X;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;

final class XIncludes
{
    /**
     * @param  list<Response>  $responses
     * @return Collection<string, array<string, mixed>>
     */
    public static function users(array $responses): Collection
    {
        return self::keyedIncludes($responses, 'users', 'id');
    }

    /**
     * @param  list<Response>  $responses
     * @return Collection<string, array<string, mixed>>
     */
    public static function media(array $responses): Collection
    {
        return self::keyedIncludes($responses, 'media', 'media_key');
    }

    /**
     * @param  list<Response>  $responses
     * @return Collection<string, array<string, mixed>>
     */
    private static function keyedIncludes(array $responses, string $include, string $key): Collection
    {
        return collect($responses)
            ->flatMap(fn (Response $response): array => (array) $response->json("includes.{$include}", []))
            ->keyBy($key);
    }
}
