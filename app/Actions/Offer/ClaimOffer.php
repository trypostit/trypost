<?php

declare(strict_types=1);

namespace App\Actions\Offer;

use App\Models\Account;
use App\Models\Offer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class ClaimOffer
{
    /**
     * Ties an available offer to an account without an active subscription.
     * An unknown, unavailable or already redeemed offer is ignored. A request
     * racing another one for the same claim finds it already written. The offer
     * is read again under a shared lock, so a claim racing an admin deleting it
     * waits for the delete and then finds the offer gone instead of failing.
     */
    public static function execute(Account $account, string $slug): ?Offer
    {
        if ($account->hasActiveSubscription()) {
            return null;
        }

        $offer = Offer::findAvailable($slug, $account);

        if (blank($offer)) {
            return null;
        }

        return DB::transaction(function () use ($account, $offer): ?Offer {
            if (blank(Offer::query()->whereKey($offer->id)->sharedLock()->first(['id']))) {
                return null;
            }

            try {
                DB::transaction(fn () => $account->offers()->syncWithoutDetaching([$offer->id => ['claimed_at' => now()]]));
            } catch (UniqueConstraintViolationException) {
            }

            return $offer;
        });
    }

    /**
     * Claims the offer an admin marked as the default, only for an account
     * left without a usable offer, so an offer from a link always wins.
     */
    public static function executeDefault(Account $account): ?Offer
    {
        if ($account->hasActiveSubscription() || filled($account->currentOffer())) {
            return null;
        }

        $slug = Offer::query()->default()->value('slug');

        if (blank($slug)) {
            return null;
        }

        return self::execute($account, $slug);
    }
}
