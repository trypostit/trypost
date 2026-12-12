<?php

declare(strict_types=1);

use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;

test('every operation keeps its stored value and price', function (Operation $operation, string $value, int $priceMicros) {
    expect($operation->value)->toBe($value)
        ->and($operation->priceMicros())->toBe($priceMicros);
})->with([
    [Operation::XPostCreate, 'x.post.create', 15_000],
    [Operation::XPostCreateWithLink, 'x.post.create_with_link', 200_000],
    [Operation::XPostRead, 'x.post.read', 5_000],
    [Operation::XUserRead, 'x.user.read', 10_000],
    [Operation::XMediaMetadataCreate, 'x.media_metadata.create', 5_000],
]);

test('every operation value reads provider.resource.action', function () {
    foreach (Operation::cases() as $operation) {
        expect($operation->value)->toMatch('/^[a-z0-9_]+\.[a-z0-9_]+\.[a-z0-9_]+$/');
    }
});

test('the cost of a quantity is the price times the quantity', function () {
    expect(Operation::XPostRead->costMicros(3))->toBe(15_000);
});

test('the transaction types keep their stored values', function () {
    expect(collect(TransactionType::cases())->map->value->all())
        ->toBe(['top_up', 'auto_top_up', 'charge', 'refund', 'adjustment']);
});
