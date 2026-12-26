<?php

declare(strict_types=1);

use App\Enums\Post\DailyLimit;
use App\Exceptions\Social\ErrorCategory;
use App\Support\Social\DailyPostingLimit;
use App\Support\Social\PublishCheckpoint;

test('tiktokPublishId reads a non-empty checkpoint', function (): void {
    expect(PublishCheckpoint::tiktokPublishId([
        PublishCheckpoint::TIKTOK_PUBLISH_ID => 'pub_in_flight',
    ]))->toBe('pub_in_flight')
        ->and(PublishCheckpoint::tiktokPublishId(['tiktok_publish_id' => '']))->toBeNull()
        ->and(PublishCheckpoint::tiktokPublishId(null))->toBeNull();
});

test('tiktokDerivativePaths returns an array or an empty list', function (): void {
    expect(PublishCheckpoint::tiktokDerivativePaths([
        PublishCheckpoint::TIKTOK_DERIVATIVE_PATHS => ['social-tiktok-photos/a.jpg'],
    ]))->toBe(['social-tiktok-photos/a.jpg'])
        ->and(PublishCheckpoint::tiktokDerivativePaths(['tiktok_derivative_paths' => 'invalid']))->toBe([])
        ->and(PublishCheckpoint::tiktokDerivativePaths(null))->toBe([]);
});

test('tiktokStatus reads a non-empty status', function (): void {
    expect(PublishCheckpoint::tiktokStatus([
        PublishCheckpoint::TIKTOK_STATUS => 'PROCESSING_DOWNLOAD',
    ]))->toBe('PROCESSING_DOWNLOAD')
        ->and(PublishCheckpoint::tiktokStatus(['tiktok_status' => '']))->toBeNull()
        ->and(PublishCheckpoint::tiktokStatus(null))->toBeNull();
});

test('instagramWorkflow returns a non-empty array when present', function (): void {
    $workflow = ['stage' => 'final_container', 'container_id' => 'c1'];

    expect(PublishCheckpoint::instagramWorkflow([
        PublishCheckpoint::INSTAGRAM_WORKFLOW => $workflow,
    ]))->toBe($workflow)
        ->and(PublishCheckpoint::instagramWorkflow(['instagram_workflow' => []]))->toBeNull()
        ->and(PublishCheckpoint::instagramWorkflow(null))->toBeNull();
});

test('threadsWorkflow returns a non-empty array when present', function (): void {
    $workflow = ['segment' => 'key', 'stage' => 'final_container', 'container_id' => 'c1'];

    expect(PublishCheckpoint::threadsWorkflow([PublishCheckpoint::THREADS_WORKFLOW => $workflow]))->toBe($workflow)
        ->and(PublishCheckpoint::threadsWorkflow(['threads_workflow' => []]))->toBeNull()
        ->and(PublishCheckpoint::threadsWorkflow(['threads_workflow' => 'c1']))->toBeNull()
        ->and(PublishCheckpoint::threadsWorkflow(null))->toBeNull();
});

test('threadsSegment changes with the container options', function (): void {
    expect(PublishCheckpoint::threadsSegment('hash', []))->toBe(PublishCheckpoint::threadsSegment('hash', []))
        ->not->toBe(PublishCheckpoint::threadsSegment('hash', ['topic_tag' => 'laravel']))
        ->not->toBe(PublishCheckpoint::threadsSegment('hash', ['reply_to_id' => 'post-1']));
});

test('instagramStatus reads a non-empty status', function (): void {
    expect(PublishCheckpoint::instagramStatus([
        PublishCheckpoint::INSTAGRAM_STATUS => 'IN_PROGRESS',
    ]))->toBe('IN_PROGRESS')
        ->and(PublishCheckpoint::instagramStatus(['instagram_status' => '']))->toBeNull()
        ->and(PublishCheckpoint::instagramStatus(null))->toBeNull();
});

test('xMedia keeps only non-empty scalar ids as strings', function (): void {
    expect(PublishCheckpoint::xMedia([
        PublishCheckpoint::X_MEDIA => [
            'image' => 'media_1',
            'video' => 1234567890,
            'empty' => '',
            'missing' => null,
            'nested' => ['id' => 'media_2'],
        ],
    ]))->toBe(['image' => 'media_1', 'video' => '1234567890']);
});

test('xMedia returns an empty list when the checkpoint is not an array', function (?array $context): void {
    expect(PublishCheckpoint::xMedia($context))->toBe([]);
})->with([
    'no context' => [null],
    'no checkpoint' => [[]],
    'scalar checkpoint' => [[PublishCheckpoint::X_MEDIA => 'media_1']],
]);

test('xAltTextKeys keeps only non-empty string keys', function (mixed $keys, array $expected): void {
    expect(PublishCheckpoint::xAltTextKeys([PublishCheckpoint::X_ALT_TEXT => $keys]))->toBe($expected);
})->with([
    'keys' => [['key_1', 'key_2'], ['key_1', 'key_2']],
    'non-string and empty keys' => [['key_1', 1234567890, '', null, ['key_2']], ['key_1']],
    'scalar checkpoint' => ['media_1', []],
    'no checkpoint' => [null, []],
]);

test('pinterestWorkflow reads a filled workflow and ignores an empty or malformed one', function (mixed $workflow, ?array $expected): void {
    expect(PublishCheckpoint::pinterestWorkflow([PublishCheckpoint::PINTEREST_WORKFLOW => $workflow]))->toBe($expected);
})->with([
    'workflow' => [['key' => 'abc', 'media_id' => '123'], ['key' => 'abc', 'media_id' => '123']],
    'empty' => [[], null],
    'string' => ['123', null],
]);

test('linkedInMedia reads a filled checkpoint and ignores an empty or malformed one', function (mixed $media, ?array $expected): void {
    expect(PublishCheckpoint::linkedInMedia([PublishCheckpoint::LINKEDIN_MEDIA => $media]))->toBe($expected);
})->with([
    'upload' => [['key' => 'abc', 'urn' => 'urn:li:video:1'], ['key' => 'abc', 'urn' => 'urn:li:video:1']],
    'empty' => [[], null],
    'string' => ['123', null],
]);

test('pinterestPinIsUnconfirmed is true only for a pin marked as sent', function (mixed $pending, bool $expected): void {
    expect(PublishCheckpoint::pinterestPinIsUnconfirmed([PublishCheckpoint::PINTEREST_PIN_PENDING => $pending]))->toBe($expected);
})->with([
    'sent' => [true, true],
    'not sent' => [false, false],
    'malformed' => ['1', false],
]);

test('linkedInPostIsUnconfirmed is true only for a post marked as sent', function (mixed $pending, bool $expected): void {
    expect(PublishCheckpoint::linkedInPostIsUnconfirmed([PublishCheckpoint::LINKEDIN_POST_PENDING => $pending]))->toBe($expected)
        ->and(PublishCheckpoint::mayHaveReachedNetwork([PublishCheckpoint::LINKEDIN_POST_PENDING => $pending]))->toBe($expected);
})->with([
    'sent' => [true, true],
    'not sent' => [false, false],
    'malformed' => ['1', false],
]);

test('uploadedMediaKey changes with the media item and its url', function (): void {
    $key = PublishCheckpoint::uploadedMediaKey('media-1', 'https://example.com/a.mp4');

    expect(PublishCheckpoint::uploadedMediaKey('media-1', 'https://example.com/a.mp4'))->toBe($key)
        ->and(PublishCheckpoint::uploadedMediaKey('media-2', 'https://example.com/a.mp4'))->not->toBe($key)
        ->and(PublishCheckpoint::uploadedMediaKey('media-1', 'https://example.com/b.mp4'))->not->toBe($key);
});

test('keptForReschedule keeps the uploads and containers a reschedule may reuse and drops the failure', function (): void {
    $threads = ['segment' => 'segment-key', 'stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'container-1', PublishCheckpoint::PUBLISH_SENT => false];
    $pinterest = ['key' => 'media-key', 'media_id' => 'pinterest-media-1'];
    $linkedIn = ['key' => 'media-key', 'urn' => 'urn:li:video:1'];
    $altText = PublishCheckpoint::xAltTextKey('uploaded-1', 'alt');

    $kept = PublishCheckpoint::keptForReschedule([
        PublishCheckpoint::THREADS_WORKFLOW => $threads,
        PublishCheckpoint::PINTEREST_WORKFLOW => $pinterest,
        PublishCheckpoint::LINKEDIN_MEDIA => $linkedIn,
        PublishCheckpoint::X_MEDIA => ['photo' => 'uploaded-1'],
        PublishCheckpoint::X_ALT_TEXT => [$altText],
        'category' => ErrorCategory::DailyLimit->value,
        DailyPostingLimit::FAILURE_LIMIT_KEY => DailyLimit::Channel->value,
        DailyPostingLimit::FAILURE_CAP_KEY => 50,
    ]);

    expect($kept)->toBe([
        PublishCheckpoint::THREADS_WORKFLOW => $threads,
        PublishCheckpoint::PINTEREST_WORKFLOW => $pinterest,
        PublishCheckpoint::LINKEDIN_MEDIA => $linkedIn,
        PublishCheckpoint::X_MEDIA => ['photo' => 'uploaded-1'],
        PublishCheckpoint::X_ALT_TEXT => [$altText],
    ])->and(PublishCheckpoint::mayHaveReachedNetwork($kept))->toBeFalse();
});

test('mayHaveReachedNetwork counts a container only once its publish was sent', function (array $workflow, bool $reached): void {
    expect(PublishCheckpoint::mayHaveReachedNetwork([PublishCheckpoint::INSTAGRAM_WORKFLOW => $workflow]))->toBe($reached)
        ->and(PublishCheckpoint::mayHaveReachedNetwork([PublishCheckpoint::THREADS_WORKFLOW => ['segment' => 'segment-key', ...$workflow]]))->toBe($reached);
})->with([
    'processing' => [['stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'container-1', PublishCheckpoint::PUBLISH_SENT => false], false],
    'written before the publish mark' => [['stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'container-1'], true],
    'publish sent' => [['stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'container-1', PublishCheckpoint::PUBLISH_SENT => true], true],
    'published' => [['stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'container-1', 'media_id' => 'media-1'], true],
    'carousel children' => [['stage' => 'carousel_children', 'child_container_ids' => ['child-1']], false],
]);

test('keptForReschedule is null when nothing can be reused', function (): void {
    expect(PublishCheckpoint::keptForReschedule(['category' => ErrorCategory::DailyLimit->value]))->toBeNull();
});
