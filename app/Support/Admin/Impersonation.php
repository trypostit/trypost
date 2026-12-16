<?php

declare(strict_types=1);

namespace App\Support\Admin;

final class Impersonation
{
    public const string SESSION_KEY = 'impersonator_id';

    public static function isActive(): bool
    {
        return session()->has(self::SESSION_KEY);
    }

    public static function impersonatorId(): ?string
    {
        return session(self::SESSION_KEY);
    }
}
