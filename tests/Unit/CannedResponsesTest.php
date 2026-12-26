<?php

declare(strict_types=1);

test('canned response variables fill the username as a mention, fall back to the handle, then to nothing, and leave any other braces as typed', function (): void {
    $content = 'Hi {name} ({first_name}, {username}) {unknown} { name }';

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
        'Hi  (, ) {unknown} { name }',
    ]);
});

test('a canned response replaces the selected text, goes at the caret, or at the end without a field', function (): void {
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

test('only the known variables of a canned response are ranges', function (): void {
    expect(callTypeScript('lib/app/cannedResponses', 'cannedResponseVariableRanges', [
        ['Hi {first_name}! {foo} {name}'],
        ['No variables { name }'],
    ]))->toBe([
        [['start' => 3, 'end' => 15], ['start' => 23, 'end' => 29]],
        [],
    ]);
});

test('a caret inside a canned response variable snaps to its nearest edge', function (): void {
    $content = 'Hi {first_name}! {foo}';

    expect(callTypeScript('lib/app/cannedResponses', 'snapCannedResponseCaret', [
        [$content, 3], [$content, 5], [$content, 9], [$content, 10], [$content, 15], [$content, 19],
    ]))->toBe([3, 3, 3, 15, 15, 19]);
});

test('a selection touching a canned response variable widens over all of it', function (): void {
    $content = 'Hi {first_name} and {name}!';

    expect(callTypeScript('lib/app/cannedResponses', 'expandCannedResponseSelection', [
        [$content, ['start' => 1, 'end' => 6]],
        [$content, ['start' => 10, 'end' => 22]],
        [$content, ['start' => 15, 'end' => 20]],
        [$content, ['start' => 3, 'end' => 15]],
    ]))->toBe([
        ['start' => 1, 'end' => 15],
        ['start' => 3, 'end' => 26],
        ['start' => 15, 'end' => 20],
        ['start' => 3, 'end' => 15],
    ]);
});

test('an arrow key jumps over a whole canned response variable and moves as usual elsewhere', function (): void {
    $content = 'Hi {name}!';

    expect(callTypeScript('lib/app/cannedResponses', 'cannedResponseCaretJump', [
        [$content, 9, 'backward'], [$content, 3, 'forward'], [$content, 6, 'backward'], [$content, 6, 'forward'],
        [$content, 3, 'backward'], [$content, 9, 'forward'], [$content, 10, 'backward'],
    ]))->toBe([3, 9, 3, 9, null, null, null]);
});

test('deleting next to, inside or across a canned response variable removes all of it', function (): void {
    $content = 'Hi {name}! {foo}';
    $caret = fn (int $offset): array => ['start' => $offset, 'end' => $offset];

    expect(callTypeScript('lib/app/cannedResponses', 'cannedResponseDeletion', [
        [$content, $caret(9), 'backward'],
        [$content, $caret(3), 'forward'],
        [$content, $caret(5), 'backward'],
        [$content, $caret(5), 'forward'],
        [$content, $caret(10), 'backward'],
        [$content, $caret(9), 'forward'],
        [$content, $caret(3), 'backward'],
        [$content, $caret(16), 'backward'],
        [$content, ['start' => 1, 'end' => 5], 'backward'],
        [$content, ['start' => 3, 'end' => 9], 'forward'],
        [$content, ['start' => 10, 'end' => 13], 'backward'],
    ]))->toBe([
        ['start' => 3, 'end' => 9],
        ['start' => 3, 'end' => 9],
        ['start' => 3, 'end' => 9],
        ['start' => 3, 'end' => 9],
        null,
        null,
        null,
        null,
        ['start' => 1, 'end' => 9],
        null,
        null,
    ]);
});
