<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

test('PostHog skips private pages and leaves the recorded consent alone', function () {
    $process = new Process(['node', base_path('tests/fixtures/posthog-harness.ts'), resource_path('js')]);
    $process->mustRun();

    $results = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);

    expect($results)->toBe([
        'privateBootInitializations' => 0,
        'normalPageInitializations' => 1,
        'normalEventAllowed' => true,
        'adminRootEventBeforeNavigationAllowed' => false,
        'similarPathEventAllowed' => true,
        'adminEventBeforeNavigationAllowed' => false,
        'adminEventAllowed' => false,
        'impersonationEventAllowed' => false,
        'restoredPageEventAllowed' => true,
        'recordingDisabled' => [true, false, true, false],
        'consentChanges' => [],
    ]);
});
