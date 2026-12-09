<?php

declare(strict_types=1);

use App\Actions\Admin\Quota\BuildXCostEstimate;
use App\Enums\SocialAccount\Platform;
use App\Enums\Wallet\WalletOperation;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Support\Wallet\Micros;
use Carbon\CarbonImmutable;

test('counts the posts TryPost created on X per UTC day, with and without a link', function () {
    config()->set('trypost.platforms.x.defuse_links', false);
    $day = CarbonImmutable::now('UTC')->startOfDay()->subDay();
    $x = SocialAccount::factory()->create(['platform' => Platform::X]);

    channelPostAt($x, $day->addHours(2), 'published', ['content' => '<p>Plain text</p>']);
    channelPostAt($x, $day->addHours(3), 'published', ['content' => '<p>Read https://example.com/post</p>']);
    channelPostAt($x, $day->addHours(4), 'published', ['content' => '<p>Bare host acme.com counts too</p>']);
    channelPostAt($x, $day->addHours(5), 'published', ['content' => '<p>Node.js is not a link</p>']);
    channelPostAt(SocialAccount::factory()->create(['platform' => Platform::LinkedIn]), $day->addHours(6), 'published', ['content' => '<p>Not X</p>']);

    $estimate = collect(BuildXCostEstimate::execute([$day->toDateString()], [$day->toDateString() => 100]))->sole();

    expect($estimate)->toMatchArray([
        'date' => $day->toDateString(),
        'reads' => 100,
        'plain' => 2,
        'with_link' => 2,
    ])
        ->and($estimate['cost_reads'])->toBe(round(100 * WalletOperation::XPostRead->priceMicros() / Micros::PER_DOLLAR, 3))
        ->and($estimate['cost_plain'])->toBe(round(2 * WalletOperation::XPostCreate->priceMicros() / Micros::PER_DOLLAR, 3))
        ->and($estimate['cost_with_link'])->toBe(round(2 * WalletOperation::XPostCreateWithUrl->priceMicros() / Micros::PER_DOLLAR, 3));
});

test('a defused link is billed as a plain post', function () {
    config()->set('trypost.platforms.x.defuse_links', true);
    $day = CarbonImmutable::now('UTC')->startOfDay();
    $x = SocialAccount::factory()->create(['platform' => Platform::X]);

    channelPostAt($x, $day->addHour(), 'published', ['content' => '<p>Read https://example.com/post</p>']);

    expect(collect(BuildXCostEstimate::execute([$day->toDateString()], []))->sole())
        ->toMatchArray(['plain' => 1, 'with_link' => 0, 'reads' => 0]);
});

test('every live reply of a thread is a post of its own', function () {
    config()->set('trypost.platforms.x.defuse_links', false);
    $day = CarbonImmutable::now('UTC')->startOfDay();
    $x = SocialAccount::factory()->create(['platform' => Platform::X]);

    channelPostAt($x, $day->addHour(), 'published', [
        'content' => '<p>Root</p>',
        'meta' => ['thread_replies' => [['text' => 'Second https://example.com'], ['text' => 'Third'], ['text' => 'Not sent']]],
        'thread_reply_ids' => ['2', '3'],
    ]);

    expect(collect(BuildXCostEstimate::execute([$day->toDateString()], []))->sole())
        ->toMatchArray(['plain' => 2, 'with_link' => 1]);
});

test('imported posts and posts that never went out cost nothing to TryPost', function () {
    config()->set('trypost.platforms.x.defuse_links', false);
    $day = CarbonImmutable::now('UTC')->startOfDay();
    $x = SocialAccount::factory()->create(['platform' => Platform::X]);

    Post::factory()->forAccount($x)->imported()->create(['content' => '<p>From X</p>', 'published_at' => $day->addHour()]);
    channelPostAt($x, $day->addHours(2), 'failed', ['content' => '<p>Refused https://example.com</p>']);

    expect(collect(BuildXCostEstimate::execute([$day->toDateString()], []))->sole())
        ->toMatchArray(['plain' => 0, 'with_link' => 0]);
});
