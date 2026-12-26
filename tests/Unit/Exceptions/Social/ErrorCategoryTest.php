<?php

declare(strict_types=1);

use App\Exceptions\Social\ErrorCategory;

test('only a failure for balance is retryable by the user', function (ErrorCategory $category): void {
    expect($category->isRetryableByUser())->toBe($category === ErrorCategory::InsufficientBalance);
})->with(ErrorCategory::cases());
