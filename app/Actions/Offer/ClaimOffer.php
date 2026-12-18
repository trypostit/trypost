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
     * Laravel writes dates without microseconds. Claims are made one at a time
     * under the account lock, so with them the latest claim is always later,
     * even within one second.
     */
    private const CLAIMED_AT_FORMAT = 'Y-m-d H:i:s.u';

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
            self::lockAccount($account);

            if (blank(Offer::query()->whereKey($offer->id)->sharedLock()->first(['id']))) {
                return null;
            }

            try {
                DB::transaction(fn () => $account->offers()->syncWithoutDetaching([$offer->id => ['claimed_at' => now()->format(self::CLAIMED_AT_FORMAT)]]));
            } catch (UniqueConstraintViolationException) {
            }

            return $offer;
        });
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
            self::lockAccount($account);

            if (filled($account->currentOffer())) {
                return null;
            }

            return self::execute($account, $slug);
        });
    }

    private static function lockAccount(Account $account): void
    {
        Account::query()->whereKey($account->id)->lockForUpdate()->first(['id']);
    }
}
