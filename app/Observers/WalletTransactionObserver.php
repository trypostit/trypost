<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\WalletTransaction;
use LogicException;

class WalletTransactionObserver
{
    private const array STAMPS = ['unconfirmed_at', 'confirmed_missing_at', 'resent_at'];

    private const array FORWARD_STAMPS = ['confirmed_missing_at', 'resent_at'];

    public function updating(WalletTransaction $transaction): void
    {
        if (! $this->onlySettlesOrStamps($transaction)) {
            throw new LogicException('Wallet transactions are append-only: only settled_at and the stamps can be set, and a stamp only moves forward.');
        }
    }

    public function deleting(): never
    {
        throw new LogicException('Wallet transactions are append-only and cannot be deleted.');
    }

    private function onlySettlesOrStamps(WalletTransaction $transaction): bool
    {
        if (filled($transaction->getOriginal('settled_at'))) {
            return false;
        }

        if ($transaction->isDirty('settled_at')) {
            return $this->onlySets($transaction, ['settled_at', 'x_post_id']);
        }

        return $this->onlySets($transaction, self::STAMPS);
    }

    /**
     * @param  list<string>  $columns
     */
    private function onlySets(WalletTransaction $transaction, array $columns): bool
    {
        $changes = collect($transaction->getDirty())->keys();

        if ($changes->diff($columns)->isNotEmpty()) {
            return false;
        }

        return $changes->every(fn (string $column): bool => $this->setsOnceOrMovesForward($transaction, $column));
    }

    private function setsOnceOrMovesForward(WalletTransaction $transaction, string $column): bool
    {
        if (blank($transaction->{$column})) {
            return false;
        }

        $original = $transaction->getOriginal($column);

        if (blank($original)) {
            return true;
        }

        return in_array($column, self::FORWARD_STAMPS, true) && $transaction->{$column}->greaterThan($original);
    }
}
