<?php

declare(strict_types=1);

use App\Actions\Wallet\CreateMissingWallets;
use App\Models\Account;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

test('it gives every account without a wallet an empty one and keeps existing wallets', function () {
    $withoutWallet = Account::factory()->create();
    $withoutWallet->wallet->delete();
    $funded = Account::factory()->create();
    Wallet::factory()->withBalance(7_000_000)->create(['account_id' => $funded->id]);

    $created = app(CreateMissingWallets::class)->execute();
    $createdAgain = app(CreateMissingWallets::class)->execute();

    $wallets = Wallet::query()->where('account_id', $withoutWallet->id)->get();

    expect($created)->toBe(1)
        ->and($createdAgain)->toBe(0)
        ->and($wallets)->toHaveCount(1)
        ->and($wallets->first()->balance_micros)->toBe(0)
        ->and($wallets->first()->auto_top_up_enabled)->toBeFalse()
        ->and(Wallet::query()->where('account_id', $funded->id)->sole()->balance_micros)->toBe(7_000_000);
});

test('the command prints how many wallets it created', function () {
    Account::factory()->count(2)->create()->each(fn (Account $account): ?bool => $account->wallet->delete());

    $this->artisan('wallets:create-missing')
        ->expectsOutput('Created 2 wallets.')
        ->assertSuccessful();
});

test('it gives a wallet to every account when they span more than one page of the query', function () {
    $accounts = collect(range(1, 1001))->map(fn (): array => [
        'id' => (string) Str::uuid7(),
        'name' => fake()->company(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $accounts->chunk(500)->each(fn ($chunk) => DB::table('accounts')->insert($chunk->values()->all()));

    $created = app(CreateMissingWallets::class)->execute();

    expect($created)->toBe(1001)
        ->and(Wallet::query()->whereIn('account_id', $accounts->pluck('id'))->count())->toBe(1001);
});

test('a wallet another process created meanwhile is kept, not duplicated', function () {
    $account = Account::factory()->create();
    $account->wallet->delete();
    Account::retrieved(function (Account $retrieved): void {
        DB::table('wallets')->insert(['id' => (string) Str::uuid7(), 'account_id' => $retrieved->id, 'balance_micros' => 4_000_000, 'created_at' => now(), 'updated_at' => now()]);
    });

    $created = app(CreateMissingWallets::class)->execute();

    expect($created)->toBe(0)
        ->and(Wallet::query()->where('account_id', $account->id)->sole()->balance_micros)->toBe(4_000_000);
});

test('a new account gets its wallet on a self-hosted install too', function () {
    config()->set('trypost.self_hosted', true);

    $account = Account::factory()->create();

    expect(Wallet::query()->where('account_id', $account->id)->sole()->balance_micros)->toBe(0);
});
