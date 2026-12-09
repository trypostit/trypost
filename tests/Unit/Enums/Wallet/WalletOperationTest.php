<?php

declare(strict_types=1);

use App\Enums\Wallet\WalletOperation;
use App\Enums\Wallet\WalletProvider;
use App\Enums\Wallet\WalletTransactionType;

test('every operation keeps its stored value and price', function (WalletOperation $operation, string $value, int $price) {
    expect($operation->value)->toBe($value)
        ->and($operation->priceMicros())->toBe($price)
        ->and($operation->provider())->toBe(WalletProvider::X);
})->with([
    [WalletOperation::XPostCreate, 'x.post.create', 15_000],
    [WalletOperation::XPostCreateWithUrl, 'x.post.create_with_url', 200_000],
    [WalletOperation::XPostRead, 'x.post.read', 5_000],
    [WalletOperation::XUserRead, 'x.user.read', 10_000],
    [WalletOperation::XMediaMetadataCreate, 'x.media_metadata.create', 5_000],
    [WalletOperation::XDmCreate, 'x.dm.create', 15_000],
    [WalletOperation::XDmEventRead, 'x.dm_event.read', 10_000],
]);

test('every operation value reads provider.resource.action and starts with its provider', function () {
    foreach (WalletOperation::cases() as $operation) {
        expect($operation->value)->toMatch('/^[a-z0-9_]+\.[a-z0-9_]+\.[a-z0-9_]+$/')
            ->and(explode('.', $operation->value)[0])->toBe($operation->provider()->value);
    }
});

test('the cost of a quantity is the price times the quantity', function () {
    expect(WalletOperation::XPostRead->costOf(3))->toBe(15_000);
});

test('the transaction types keep their stored values', function () {
    expect(collect(WalletTransactionType::cases())->map->value->all())
        ->toBe(['top_up', 'auto_top_up', 'charge', 'refund', 'adjustment']);
});
