<?php

declare(strict_types=1);

namespace App\Support\Social;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;

final class XResponseIds
{
    /**
     * A lookup by id answers one resource in `data`; a list answers several.
     *
     * @return list<string>
     */
    public static function fromResponse(Response $response): array
    {
        $resources = (array) $response->json('data', []);

        if (! Arr::isList($resources)) {
            $resources = [$resources];
        }

        return collect($resources)
            ->pluck('id')
            ->filter(fn (mixed $id): bool => filled($id))
            ->map(fn (mixed $id): string => (string) $id)
            ->values()
            ->all();
    }

    public static function at(Response $response, string $path): ?string
    {
        return transform($response->json($path), fn (mixed $id): string => (string) $id);
    }
}
