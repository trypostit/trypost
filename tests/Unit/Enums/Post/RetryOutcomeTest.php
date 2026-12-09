<?php

declare(strict_types=1);

use App\Enums\Post\RetryOutcome;

test('every outcome names the field and the message the admin shows', function (RetryOutcome $outcome, string $field, string $message) {
    expect($outcome->errorField())->toBe($field)
        ->and($outcome->message())->toBe($message);
})->with([
    'queued' => [RetryOutcome::Queued, 'post', 'A publish attempt was queued.'],
    'not retryable' => [RetryOutcome::NotRetryable, 'post', 'Only a failed post with a channel can be retried.'],
    'comment pending without the post' => [RetryOutcome::CommentPendingWithoutPost, 'post', "Instagram didn't confirm the first comment. Check the post on Instagram before trying again."],
    'awaits the network check' => [RetryOutcome::AwaitsNetworkCheck, 'confirmed_missing_on_network', 'Check on the network that what TryPost sent is missing, then confirm.'],
    'held by a block' => [RetryOutcome::HeldByBlock, 'post', 'The author or the account owner is blocked: unblock them to retry this post.'],
    'changed meanwhile' => [RetryOutcome::ChangedMeanwhile, 'post', 'The post changed meanwhile; nothing was retried.'],
]);
