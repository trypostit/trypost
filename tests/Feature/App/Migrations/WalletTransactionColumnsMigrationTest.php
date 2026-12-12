<?php

declare(strict_types=1);

use App\Models\Wallet;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->columnsMigration = require database_path('migrations/2026_12_12_184754_move_x_charge_meta_to_columns_on_wallet_transactions_table.php');
    $this->attemptMigration = require database_path('migrations/2026_12_12_184758_add_attempt_to_wallet_transactions_table.php');
    $this->accountIds = [];
});

afterEach(function () {
    if (! Schema::hasColumn('wallet_transactions', 'segment')) {
        $this->columnsMigration->up();
    }

    if (! Schema::hasColumn('wallet_transactions', 'attempt')) {
        $this->attemptMigration->up();
    }

    DB::table('accounts')->whereIn('id', $this->accountIds)->delete();
});

function legacyWalletTransaction(Wallet $wallet, ?string $key, ?array $meta): string
{
    $id = (string) Str::uuid7();

    DB::table('wallet_transactions')->insert([
        'id' => $id,
        'wallet_id' => $wallet->id,
        'type' => 'charge',
        'operation' => 'x.post.create',
        'quantity' => 1,
        'unit_price_micros' => 15_000,
        'amount_micros' => -15_000,
        'balance_after_micros' => 0,
        'idempotency_key' => $key,
        'meta' => transform($meta, fn (array $meta): string => json_encode($meta)),
        'created_at' => now(),
    ]);

    return $id;
}

function storedWalletTransaction(string $id): object
{
    $transaction = DB::table('wallet_transactions')->where('id', $id)->first();
    $transaction->meta = transform($transaction->meta, fn (string $meta): array => json_decode($meta, true));

    return $transaction;
}

test('the queried meta keys move to columns and the attempt number leaves the key', function () {
    $this->attemptMigration->down();
    $this->columnsMigration->down();
    $wallet = Wallet::factory()->create();
    $this->accountIds[] = $wallet->account_id;

    $first = legacyWalletTransaction($wallet, 'x-post:1:0:abc', ['segment' => 0, 'unconfirmed' => true, 'confirmed_missing' => true, 'resent' => true]);
    $second = legacyWalletTransaction($wallet, 'x-post:1:0:abc#2', ['segment' => 0, 'x_post_id' => '1900']);
    $reconciled = legacyWalletTransaction($wallet, 'x-post-reconciled:1:1', ['segment' => 1, 'reconciled' => true]);
    $read = legacyWalletTransaction($wallet, null, ['requested' => 3]);

    $this->columnsMigration->up();
    $this->attemptMigration->up();

    $first = storedWalletTransaction($first);
    $second = storedWalletTransaction($second);
    $reconciled = storedWalletTransaction($reconciled);
    $read = storedWalletTransaction($read);

    expect([$first->idempotency_key, (int) $first->attempt, (int) $first->segment, $first->meta])->toEqual(['x-post:1:0:abc', 1, 0, null])
        ->and([$first->unconfirmed_at, $first->confirmed_missing_at, $first->resent_at])->each->not->toBeNull()
        ->and([$second->idempotency_key, (int) $second->attempt, $second->x_post_id, $second->meta])->toEqual(['x-post:1:0:abc', 2, '1900', null])
        ->and($second->unconfirmed_at)->toBeNull()
        ->and([(int) $reconciled->segment, $reconciled->meta])->toEqual([1, ['reconciled' => true]])
        ->and([$read->segment, $read->meta, (int) $read->attempt])->toEqual([null, ['requested' => 3], 1]);
});

test('a key may repeat with another attempt but not with the same one', function () {
    $wallet = Wallet::factory()->create();
    $this->accountIds[] = $wallet->account_id;
    legacyWalletTransaction($wallet, 'x-post:1:0:abc', null);
    DB::table('wallet_transactions')->where('wallet_id', $wallet->id)->update(['attempt' => 2]);
    legacyWalletTransaction($wallet, 'x-post:1:0:abc', null);

    expect(DB::table('wallet_transactions')->where('idempotency_key', 'x-post:1:0:abc')->count())->toBe(2)
        ->and(fn () => DB::transaction(fn () => legacyWalletTransaction($wallet, 'x-post:1:0:abc', null)))->toThrow(UniqueConstraintViolationException::class);
});

test('down puts the columns back into the meta and the attempt number back into the key', function () {
    $wallet = Wallet::factory()->create();
    $this->accountIds[] = $wallet->account_id;
    $id = legacyWalletTransaction($wallet, 'x-post:1:0:abc', ['segment' => 0]);
    DB::table('wallet_transactions')->where('id', $id)->update(['attempt' => 3, 'x_post_id' => '1900', 'resent_at' => now()]);

    $this->attemptMigration->down();
    $this->columnsMigration->down();

    $transaction = storedWalletTransaction($id);

    expect($transaction->idempotency_key)->toBe('x-post:1:0:abc#3')
        ->and($transaction->meta)->toEqual(['segment' => 0, 'x_post_id' => '1900', 'resent' => true])
        ->and(Schema::hasColumns('wallet_transactions', ['attempt', 'segment', 'x_post_id', 'resent_at']))->toBeFalse();
});
