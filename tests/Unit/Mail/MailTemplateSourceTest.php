<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

$sources = fn (): array => [
    ...File::glob(dirname(__DIR__, 3).'/maizzle/components/*.vue'),
    ...File::glob(dirname(__DIR__, 3).'/maizzle/templates/*.vue'),
];

test('no email source closes Raw on its own tag, which drops the content that follows it', function () use ($sources): void {
    expect($sources())->not->toBeEmpty();

    foreach ($sources() as $path) {
        expect(preg_match('/<Raw\b[^<]*\/>/', File::get($path)))->toBe(0, basename($path).' must close Raw with </Raw>.');
    }
});

test('Blade in the text of an email source is always inside Raw', function () use ($sources): void {
    foreach ($sources() as $path) {
        $text = Str::of(File::get($path))
            ->replaceMatches('/<script\b.*?<\/script>/s', '')
            ->replaceMatches('/<style\b.*?<\/style>/s', '')
            ->replaceMatches('/<Raw\b[^>]*>.*?<\/Raw>/s', '')
            ->replaceMatches('/="[^"]*"/', '')
            ->toString();

        expect(preg_match('/\{\{|\{!!|@[a-z]+/', $text))->toBe(0, basename($path).' has Blade outside Raw.');
    }
});

test('every email template has its compiled view and every view its template', function (): void {
    $root = dirname(__DIR__, 3);
    $templates = collect(File::glob("{$root}/maizzle/templates/*.vue"))->map(fn (string $path): string => basename($path, '.vue'));
    $views = collect(File::glob("{$root}/resources/views/mail/*.blade.php"))->map(fn (string $path): string => basename($path, '.blade.php'));

    expect($templates->all())->not->toBeEmpty()->toBe($views->all());
});
