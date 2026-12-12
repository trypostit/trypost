<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateMissingWallets
{
    private const int CHUNK_SIZE = 100;

    public function execute(): int
    {
        $created = 0;

        DB::table('accounts')
            ->select('id')
            ->whereNotExists(fn (Builder $query): Builder => $query
                ->select(DB::raw(1))
                ->from('wallets')
                ->whereColumn('wallets.account_id', 'accounts.id'))
            ->chunkById(self::CHUNK_SIZE, function (Collection $accounts) use (&$created): void {
                $now = now();

                $created += DB::table('wallets')->insertOrIgnore($accounts->map(fn (object $account): array => [
                    'id' => (string) Str::uuid7(),
                    'account_id' => $account->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all());
            });

        return $created;
    }
}
