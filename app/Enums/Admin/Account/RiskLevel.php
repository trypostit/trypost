<?php

declare(strict_types=1);

namespace App\Enums\Admin\Account;

enum RiskLevel: string
{
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    public const int HIGH_SCORE = 4;

    public const int MEDIUM_SCORE = 2;

    /** No level for a score of zero: the account shows no signal. */
    public static function fromScore(int $score): ?self
    {
        if ($score <= 0) {
            return null;
        }

        if ($score >= self::HIGH_SCORE) {
            return self::High;
        }

        if ($score >= self::MEDIUM_SCORE) {
            return self::Medium;
        }

        return self::Low;
    }
}
