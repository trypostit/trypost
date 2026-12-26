<?php

declare(strict_types=1);

use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;

test('every operation keeps its stored value, price and kind', function (Operation $operation, string $value, int $priceMicros, bool $isWrite, bool $isXPostCreate): void {
    expect($operation->value)->toBe($value)
        ->and($operation->priceMicros())->toBe($priceMicros)
        ->and($operation->isWrite())->toBe($isWrite)
        ->and($operation->isXPostCreate())->toBe($isXPostCreate);
})->with([
    [Operation::XPostCreate, 'x.post.create', 15_000, true, true],
    [Operation::XPostCreateWithLink, 'x.post.create_with_link', 200_000, true, true],
    [Operation::XPostRead, 'x.post.read', 5_000, false, false],
    [Operation::XUserRead, 'x.user.read', 10_000, false, false],
    [Operation::XMediaMetadataCreate, 'x.media_metadata.create', 5_000, true, false],
    [Operation::XDirectMessageEventRead, 'x.dm_event.read', 10_000, false, false],
    [Operation::XDirectMessageCreate, 'x.dm.create', 15_000, true, false],
]);

test('every operation value reads provider.resource.action', function (): void {
    foreach (Operation::cases() as $operation) {
        expect($operation->value)->toMatch('/^[a-z0-9_]+\.[a-z0-9_]+\.[a-z0-9_]+$/');
    }
});

test('the cost of a quantity is the price times the quantity', function (): void {
    expect(Operation::XPostRead->costMicros(3))->toBe(15_000);
});

test('the transaction types keep their stored values', function (): void {
    expect(collect(TransactionType::cases())->map->value->all())
        ->toBe(['top_up', 'auto_top_up', 'charge', 'refund', 'adjustment']);
});
