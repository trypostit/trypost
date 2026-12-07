<?php

declare(strict_types=1);

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * @param  list<array{settings: array<string, string|null>, location: array{hostname: string, port: string, protocol: string}}>  $cases
 * @return list<array{wsHost: string, wsPort: int, wssPort: int, forceTLS: bool}>
 */
function reverbConnections(array $cases): array
{
    $node = (new ExecutableFinder)->find('node');

    if ($node === null) {
        test()->markTestSkipped('node is unavailable');
    }

    $process = (new Process([
        $node,
        base_path('tests/fixtures/reverb-connection-harness.ts'),
        resource_path('js'),
        json_encode($cases, JSON_THROW_ON_ERROR),
    ]))->mustRun();

    return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
}

test('without a Reverb host baked into the build, the socket dials the page\'s own host, port and scheme', function () {
    $connections = reverbConnections([
        ['settings' => [], 'location' => ['hostname' => 'post.example.com', 'port' => '', 'protocol' => 'https:']],
        ['settings' => ['host' => '', 'port' => '', 'scheme' => ''], 'location' => ['hostname' => 'localhost', 'port' => '8000', 'protocol' => 'http:']],
        ['settings' => [], 'location' => ['hostname' => 'trypost.up.railway.app', 'port' => '', 'protocol' => 'http:']],
    ]);

    expect($connections)->toBe([
        ['wsHost' => 'post.example.com', 'wsPort' => 80, 'wssPort' => 443, 'forceTLS' => true],
        ['wsHost' => 'localhost', 'wsPort' => 8000, 'wssPort' => 8000, 'forceTLS' => false],
        ['wsHost' => 'trypost.up.railway.app', 'wsPort' => 80, 'wssPort' => 443, 'forceTLS' => false],
    ]);
});

test('a Reverb host baked into the build wins over the page location', function () {
    $connections = reverbConnections([
        ['settings' => ['host' => 'localhost', 'port' => '8080', 'scheme' => 'http'], 'location' => ['hostname' => 'localhost', 'port' => '8000', 'protocol' => 'http:']],
        ['settings' => ['host' => 'ws.example.com'], 'location' => ['hostname' => 'post.example.com', 'port' => '', 'protocol' => 'http:']],
        ['settings' => ['host' => 'ws.example.com', 'port' => '6001', 'scheme' => 'https'], 'location' => ['hostname' => 'post.example.com', 'port' => '', 'protocol' => 'http:']],
    ]);

    expect($connections)->toBe([
        ['wsHost' => 'localhost', 'wsPort' => 8080, 'wssPort' => 8080, 'forceTLS' => false],
        ['wsHost' => 'ws.example.com', 'wsPort' => 80, 'wssPort' => 443, 'forceTLS' => true],
        ['wsHost' => 'ws.example.com', 'wsPort' => 6001, 'wssPort' => 6001, 'forceTLS' => true],
    ]);
});
