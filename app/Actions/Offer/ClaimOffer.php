<?php

declare(strict_types=1);

namespace App\Actions\Offer;

use App\Models\Account;
use App\Models\Offer;
use App\Support\Admin\Impersonation;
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
     * The account row is locked first, so a default claim racing this one
     * sees it once it gets the lock (`executeDefault()`).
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
            Account::query()->lockForUpdate()->find($account->id);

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

    /** @param  list<?string>  $slugs */
    public static function executeFirst(Account $account, array $slugs): ?Offer
    {
        foreach (collect($slugs)->filter() as $slug) {
            $offer = self::execute($account, $slug);

            if (filled($offer)) {
                return $offer;
            }
        }

        if (Impersonation::isActive()) {
            return null;
        }

        return self::executeDefault($account);
    }

    public static function executeDefault(Account $account): ?Offer
    {
        if ($account->hasActiveSubscription()) {
            return null;
        }

        $slug = Offer::query()->default()->value('slug');

        if (blank($slug)) {
            return null;
        }

        if (filled($account->currentOffer())) {
            return null;
        }

        if (blank(Offer::findAvailable($slug, $account))) {
            return null;
        }

        return DB::transaction(function () use ($account, $slug): ?Offer {
            Account::query()->lockForUpdate()->find($account->id);

            if (filled($account->currentOffer())) {
                return null;
            }

            return self::execute($account, $slug);
        });
    }
}
