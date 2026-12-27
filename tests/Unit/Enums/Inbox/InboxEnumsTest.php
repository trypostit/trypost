<?php

declare(strict_types=1);

use App\Enums\Inbox\InboxDateRange;
use App\Enums\Inbox\ReviewReplyState;
use App\Enums\Inbox\ScoreLevel;

test('each score band ends where the next begins', function (int $score, ScoreLevel $level) {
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

test('a Google review reply state maps to ours, and an unknown one to none', function (?string $google, ?ReviewReplyState $state) {
    expect(ReviewReplyState::fromGoogle($google))->toBe($state);
})->with([
    ['PENDING', ReviewReplyState::Pending],
    ['APPROVED', ReviewReplyState::Approved],
    ['REJECTED', ReviewReplyState::Rejected],
    ['REVIEW_REPLY_STATE_UNSPECIFIED', null],
    [null, null],
]);

test('each date range starts that long ago', function (InboxDateRange $range, string $since) {
    $this->freezeTime();

    expect($range->since()->equalTo(now()->modify($since)))->toBeTrue();
})->with([
    [InboxDateRange::Last7Days, '-7 days'],
    [InboxDateRange::Last30Days, '-30 days'],
    [InboxDateRange::Last6Months, '-6 months'],
    [InboxDateRange::Last12Months, '-12 months'],
]);
