<?php

declare(strict_types=1);

use App\Actions\Wallet\CreateMissingWallets;
use App\Models\Account;
use App\Models\Wallet;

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
