<?php

declare(strict_types=1);

use App\Actions\Admin\RecordAction;
use App\Enums\Admin\ActionType;
use App\Models\Activity;
use App\Models\User;

test('it records who did what to whom', function (): void {
    $admin = User::factory()->create();
    $user = User::factory()->create();

    app(RecordAction::class)->execute($admin, ActionType::BlockUser, $user, ['reason' => 'Spam']);

    $activity = Activity::query()->inLog(RecordAction::LOG)->sole();

    expect($activity->event)->toBe('user.blocked')
        ->and($activity->causer->is($admin))->toBeTrue()
        ->and($activity->subject->is($user))->toBeTrue()
        ->and($activity->subject_type)->toBe('user')
        ->and($activity->getProperty('reason'))->toBe('Spam')
        ->and($activity->getProperty('ip'))->toBe('127.0.0.1');
});

test('the admin stays the causer while another user is signed in', function (): void {
    $admin = User::factory()->create();
    $impersonated = User::factory()->create();

    $this->actingAs($impersonated);

    app(RecordAction::class)->execute($admin, ActionType::StopImpersonation, $impersonated);

    expect(Activity::query()->sole()->causer->is($admin))->toBeTrue();
});

test('activities are listed for a subject, newest first', function (): void {
    $admin = User::factory()->create();
    $user = User::factory()->create();
    $action = app(RecordAction::class);

    $action->execute($admin, ActionType::BlockUser, $user);
    $this->travel(1)->minute();
    $action->execute($admin, ActionType::UnblockUser, $user);

    expect(Activity::query()->inLog(RecordAction::LOG)->forSubject($user)->latest()->pluck('event')->all())
        ->toBe(['user.unblocked', 'user.blocked']);
});
