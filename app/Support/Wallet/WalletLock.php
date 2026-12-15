<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use App\Models\Wallet;
use Closure;
use Illuminate\Support\Facades\DB;

final class WalletLock
{
    public const int DEADLOCK_ATTEMPTS = 3;

    /**
     * @template TResult
     *
     * @param  Closure(Wallet): TResult  $work
     * @return TResult
     */
    public static function run(string $walletId, Closure $work): mixed
    {
        return DB::transaction(
            fn (): mixed => $work(Wallet::query()->lockForUpdate()->findOrFail($walletId)),
            attempts: self::DEADLOCK_ATTEMPTS,
        );
    }
}
