<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Str;

test('activity log cleanup is scheduled daily with --force as a flag', function () {
    $event = scheduledEvent('activitylog:clean');

    expect($event)->not->toBeNull()
        ->and((string) $event->command)->toContain('activitylog:clean --force')
        ->and((string) $event->command)->not->toContain('--force=')
        ->and($event->expression)->toBe(cronOf(fn (Event $event): Event => $event->daily()))
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->onOneServer)->toBeTrue();
});

test('the scheduled activity log cleanup command succeeds', function () {
    $event = scheduledEvent('activitylog:clean');
    $command = Str::of((string) $event->command)->afterLast('artisan')->trim(" '")->toString();

    $this->artisan($command)->assertSuccessful();
});
