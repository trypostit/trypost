<?php

declare(strict_types=1);

use App\Actions\Auth\ListActiveSessions;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('lists the user live sessions, most recent first, flagging the current one', function (): void {
    config(['session.driver' => 'database', 'session.lifetime' => 120]);
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $table = config('session.table', 'sessions');
    $olderAt = now()->subHour()->startOfSecond();

    DB::table($table)->insert([
        ['id' => 'older', 'user_id' => $user->id, 'ip_address' => '203.0.113.1', 'user_agent' => 'Firefox', 'payload' => '', 'last_activity' => $olderAt->timestamp],
        ['id' => 'current', 'user_id' => $user->id, 'ip_address' => '203.0.113.2', 'user_agent' => 'Chrome', 'payload' => '', 'last_activity' => now()->timestamp],
        ['id' => 'expired', 'user_id' => $user->id, 'ip_address' => '203.0.113.4', 'user_agent' => 'Edge', 'payload' => '', 'last_activity' => now()->subMinutes(121)->timestamp],
        ['id' => 'someone-else', 'user_id' => $otherUser->id, 'ip_address' => '203.0.113.3', 'user_agent' => 'Safari', 'payload' => '', 'last_activity' => now()->timestamp],
    ]);

    $sessions = ListActiveSessions::execute($user, 'current');

    expect(array_column($sessions, 'id'))->toBe([hash('sha256', 'current'), hash('sha256', 'older')])
        ->and(array_column($sessions, 'is_current'))->toBe([true, false])
        ->and($sessions[1])->toBe([
            'id' => hash('sha256', 'older'),
            'user_agent' => 'Firefox',
            'ip' => '203.0.113.1',
            'last_active' => $olderAt->utc()->toIso8601String(),
            'is_current' => false,
        ]);
});

test('never hands a session id to the page, since it is the session cookie', function (): void {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    DB::table(config('session.table', 'sessions'))->insert(['id' => 'secret-cookie-value', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);

    expect(json_encode(ListActiveSessions::execute($user, 'secret-cookie-value')))->not->toContain('secret-cookie-value');
});

test('lists nothing when sessions are not kept in the database', function (): void {
    config(['session.driver' => 'array']);

    expect(ListActiveSessions::execute(User::factory()->create(), 'any'))->toBe([]);
});
