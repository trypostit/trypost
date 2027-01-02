<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

test('PostHog starts on the first tracked page and sends nothing from a page the server keeps private', function (): void {
    $process = new Process(['node', base_path('tests/fixtures/posthog-harness.ts'), resource_path('js')]);
    $process->mustRun();

    $results = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);

    expect($results)->toBe([
        'privateBootInitializations' => 0,
        'trackedPageInitializations' => 1,
        'trackedEventAllowed' => true,
        'privatePageEventAllowed' => false,
        'backOnTrackedPageEventAllowed' => true,
        'recordingDisabled' => [false, true, false],
    ]);
});
