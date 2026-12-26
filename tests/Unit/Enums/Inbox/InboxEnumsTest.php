<?php

declare(strict_types=1);

use App\Enums\GoogleBusiness\ReviewReplyState as GoogleReviewReplyState;
use App\Enums\Inbox\InboxDateRange;
use App\Enums\Inbox\ReviewReplyState;
use App\Enums\Inbox\ScoreLevel;

test('each score band ends where the next begins', function (int $score, ScoreLevel $level): void {
    expect(ScoreLevel::fromScore($score))->toBe($level);
})->with([
    [0, ScoreLevel::GettingStarted],
    [20, ScoreLevel::GettingStarted],
    [21, ScoreLevel::FindingYourVoice],
    [40, ScoreLevel::FindingYourVoice],
    [41, ScoreLevel::ReplyingRegularly],
    [60, ScoreLevel::ReplyingRegularly],
    [61, ScoreLevel::ConversingConsistently],
    [80, ScoreLevel::ConversingConsistently],
    [81, ScoreLevel::CommunityChampion],
    [100, ScoreLevel::CommunityChampion],
]);

test('a Google review reply state maps to ours, and an unspecified one to the state its caller knows', function (GoogleReviewReplyState $google, ReviewReplyState $state): void {
    expect(ReviewReplyState::fromGoogle($google, whenUnspecified: ReviewReplyState::Approved))->toBe($state);
})->with([
    [GoogleReviewReplyState::Pending, ReviewReplyState::Pending],
    [GoogleReviewReplyState::Approved, ReviewReplyState::Approved],
    [GoogleReviewReplyState::Rejected, ReviewReplyState::Rejected],
    [GoogleReviewReplyState::Unspecified, ReviewReplyState::Approved],
]);

test('a missing or unknown Google review reply state reads as unspecified', function (mixed $value, GoogleReviewReplyState $state): void {
    expect(GoogleReviewReplyState::fromApi($value))->toBe($state);
})->with([
    ['PENDING', GoogleReviewReplyState::Pending],
    ['REVIEW_REPLY_STATE_UNSPECIFIED', GoogleReviewReplyState::Unspecified],
    ['A_STATE_GOOGLE_ADDS_LATER', GoogleReviewReplyState::Unspecified],
    [null, GoogleReviewReplyState::Unspecified],
]);

test('each date range starts that long ago', function (InboxDateRange $range, string $since): void {
    $this->freezeTime();

    expect($range->since()->equalTo(now()->modify($since)))->toBeTrue();
})->with([
    [InboxDateRange::Last7Days, '-7 days'],
    [InboxDateRange::Last30Days, '-30 days'],
    [InboxDateRange::Last6Months, '-6 months'],
    [InboxDateRange::Last12Months, '-12 months'],
]);
