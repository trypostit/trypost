<?php

declare(strict_types=1);

namespace App\Actions\Admin\Billing;

use App\Enums\Admin\Billing\SubscriptionStatusFilter;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Builder;

class ListSubscriptions
{
    /** @return Builder<Subscription> */
    public static function execute(SubscriptionStatusFilter $status, ?string $search = null): Builder
    {
        $subscriptions = Subscription::query()
            ->billed()
            ->when(filled($search), fn (Builder $query): Builder => $query->whereHas('owner.owner', fn (Builder $owner): Builder => $owner->search($search)));

        return $status->apply($subscriptions, now('UTC'))
            ->with(['owner.owner', 'owner.redeemedOffers'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /** @return array<string, int> */
    public static function statusCounts(?string $search = null): array
    {
        return collect(SubscriptionStatusFilter::cases())
            ->mapWithKeys(fn (SubscriptionStatusFilter $status): array => [
                $status->value => $status->apply(
                    Subscription::query()
                        ->billed()
                        ->when(filled($search), fn (Builder $query): Builder => $query->whereHas('owner.owner', fn (Builder $owner): Builder => $owner->search($search))),
                    now('UTC'),
                )->count(),
            ])
            ->all();
    }
}
