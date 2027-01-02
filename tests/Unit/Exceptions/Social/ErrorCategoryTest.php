<?php

declare(strict_types=1);

use App\Exceptions\Social\ErrorCategory;

test('only a failure for balance or for a channel past the plan is retryable by the user', function (ErrorCategory $category): void {
    expect($category->isRetryableByUser())->toBe(in_array($category, [ErrorCategory::InsufficientBalance, ErrorCategory::ChannelOverPlan], true));
})->with(ErrorCategory::cases());
