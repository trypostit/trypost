<?php

declare(strict_types=1);

use App\Support\PostMediaRules;

test('hosted media rules require id, path and url', function (): void {
    $rules = PostMediaRules::hostedRules();

    expect($rules['media.*.id'])->toContain('required')
        ->and($rules['media.*.path'])->toContain('required')
        ->and($rules['media.*.url'])->toContain('required')
        ->and($rules['media.*.url'])->not->toContain('url:http,https');
});

test('api media rules accept one reference per item and drop the snapshot keys', function (): void {
    $rules = PostMediaRules::rules();

    expect($rules)->toHaveKeys(['media', 'media.*', 'media.*.upload_token', 'media.*.url', 'media.*.id', 'media.*.alt', 'media.*.meta'])
        ->and($rules['media.*.url'])->toContain('url:http,https')
        ->and($rules['media.*.upload_token'])->toContain('uuid')
        ->and($rules)->not->toHaveKeys(['media.*.path', 'media.*.type', 'media.*.mime_type', 'media.*.size', 'media.*.original_filename']);
});

test('api media rules can target a destination list', function (): void {
    expect(PostMediaRules::rules('destinations.*.media'))->toHaveKeys(['destinations.*.media', 'destinations.*.media.*.upload_token']);
});

test('both variants keep the meta rule so validated() preserves it', function (): void {
    expect(PostMediaRules::rules())->toHaveKey('media.*.meta')
        ->and(PostMediaRules::hostedRules())->toHaveKey('media.*.meta');
});
