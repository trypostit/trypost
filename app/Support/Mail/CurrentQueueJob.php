<?php

declare(strict_types=1);

namespace App\Support\Mail;

use Illuminate\Contracts\Queue\Job;

final class CurrentQueueJob
{
    private static ?Job $job = null;

    public static function set(?Job $job): void
    {
        self::$job = $job;
    }

    public static function get(): ?Job
    {
        return self::$job;
    }
}
