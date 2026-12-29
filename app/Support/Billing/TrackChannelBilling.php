<?php

declare(strict_types=1);

namespace App\Support\Billing;

use App\Enums\PostHog\ChannelBillingEvent;
use App\Jobs\PostHog\CaptureAccountEvent;
use App\Models\Account;
use App\Services\PostHogService;

final class TrackChannelBilling
{
    /**
     * @param  array<string, int>  $properties
     */
    public static function capture(Account $account, ChannelBillingEvent $event, array $properties): void
    {
        rescue(function () use ($account, $event, $properties): void {
            CaptureAccountEvent::dispatchIf(
                PostHogService::isEnabled(),
                (string) (auth()->id() ?? $account->owner_id),
                (string) $account->id,
                $event,
                $properties,
            );
        });
    }
}
