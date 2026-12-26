<?php

declare(strict_types=1);

use App\Models\Post;
use App\Support\Wallet\ChargeKey;

test('a create key holds the segment and its hash, and the parent of a reply', function (): void {
    $post = (new Post)->forceFill(['id' => 'post-1']);

    expect(ChargeKey::forXCreate($post, 0, 'abc', null))->toBe('x-post:post-1:0:abc')
        ->and(ChargeKey::forXCreate($post, 1, 'def', '1900'))->toBe('x-post:post-1:1:def:1900');
});

test('a back-charge key holds the segment only', function (): void {
    $post = (new Post)->forceFill(['id' => 'post-1']);

    expect(ChargeKey::forXReconciled($post, 2))->toBe('x-post-reconciled:post-1:2');
});
