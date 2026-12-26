<?php

declare(strict_types=1);

use App\Enums\User\Locale;

test('chat support copy exists in every locale', function (string $locale): void {
    expect(__('sidebar.support.chat', [], $locale))
        ->not->toBe('sidebar.support.chat')
        ->not->toBeEmpty();
})->with(Locale::values());

test('english chat support copy is chat support', function (): void {
    expect(__('sidebar.support.chat'))->toBe('Chat support');
});

test('community group copy exists in every locale', function (string $locale): void {
    expect(__('sidebar.support.community', [], $locale))
        ->not->toBe('sidebar.support.community')
        ->not->toBeEmpty();
})->with(Locale::values());

test('english community group copy is community', function (): void {
    expect(__('sidebar.support.community'))->toBe('Community');
});

test('the support menu opens crisp only on cloud', function (): void {
    expect(file_get_contents(resource_path('js/components/app/WorkspaceMenuContent.vue')))
        ->toContain('page.props.selfHosted === false')
        ->toContain('openSupportChat');

    expect(file_get_contents(resource_path('js/lib/app/supportChat.ts')))
        ->toContain("['do', 'chat:show']")
        ->toContain("['do', 'chat:open']");
});
