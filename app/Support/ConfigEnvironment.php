<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

final class ConfigEnvironment
{
    public static function baseUrl(string $key, string $default): string
    {
        return Str::rtrim((string) env($key, $default), '/');
    }

    /**
     * OAuth scopes from a comma- or space-separated env value.
     *
     * @return list<string>
     */
    public static function oauthScopes(string $key, string $default): array
    {
        $configured = (string) env($key);
        $scopes = filled($configured) ? $configured : $default;

        return OAuthScopes::parse($scopes);
    }

    public static function positiveIntOrOff(string $key, int $default): ?int
    {
        $configured = env($key);

        if ($configured === null) {
            return $default;
        }

        if (! is_numeric($configured)) {
            return null;
        }

        $value = (int) $configured;

        if ($value <= 0) {
            return null;
        }

        return $value;
    }

    /** @return list<string> */
    public static function commaSeparated(string $key): array
    {
        return Str::of((string) env($key))
            ->explode(',')
            ->map(fn (string $value): string => Str::trim($value))
            ->filter()
            ->values()
            ->all();
    }
}
