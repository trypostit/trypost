<?php

declare(strict_types=1);

test('canned response variables fall back to the handle, then to nothing, and leave any other braces as typed', function () {
    $content = 'Hi {name} ({first_name}, @{username}) {unknown} { name }';

    $filled = callTypeScript('lib/app/cannedResponses', 'fillCannedResponse', [
        [$content, ['name' => '  Maria Silva ', 'username' => 'maria.bsky.social']],
        [$content, ['name' => null, 'username' => 'ana']],
        [$content, ['name' => '', 'username' => '@@ana']],
        [$content, ['name' => null, 'username' => null]],
    ]);

    expect($filled)->toBe([
        'Hi Maria Silva (Maria, @maria.bsky.social) {unknown} { name }',
        'Hi ana (ana, @ana) {unknown} { name }',
        'Hi ana (ana, @ana) {unknown} { name }',
        'Hi  (, @) {unknown} { name }',
    ]);
});

test('a canned response replaces the selected text, goes at the caret, or at the end without a field', function () {
    $inserted = callTypeScript('lib/app/cannedResponses', 'insertAtSelection', [
        ['Hello world!', 'there', ['selectionStart' => 6, 'selectionEnd' => 11]],
        ['Hello world!', 'big ', ['selectionStart' => 6, 'selectionEnd' => 6]],
        ['Hello', ' there', null],
    ]);

    expect($inserted)->toBe([
        ['text' => 'Hello there!', 'caret' => 11],
        ['text' => 'Hello big world!', 'caret' => 10],
        ['text' => 'Hello there', 'caret' => 11],
    ]);
});
