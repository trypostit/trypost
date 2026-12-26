<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->admin = admin();
    $this->user = User::factory()->create();
    DB::table('sessions')->insert(['id' => 'left-over', 'user_id' => $this->user->id, 'ip_address' => '203.0.113.7', 'user_agent' => 'Safari', 'payload' => '', 'last_activity' => now()->timestamp]);
});

test('a profile shows no sessions when another driver keeps them, whatever the table holds', function (): void {
    config(['session.driver' => 'array']);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', $this->user))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('overview.last_seen.at', null)
            ->where('overview.last_seen.ip', null)
            ->reloadOnly('activity', fn (AssertableInertia $reload) => $reload->where('activity.sessions', [])),
        );
});

test('a profile reads the sessions table under the database driver', function (): void {
    config(['session.driver' => 'database']);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'activity']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'activity',
            fn (AssertableInertia $reload) => $reload
                ->has('activity.sessions', 1)
                ->where('activity.sessions.0.ip', '203.0.113.7'),
        ));
});

test('the sessions list leaves expired sessions out and the overview retains the last seen date', function (): void {
    config(['session.driver' => 'database', 'session.lifetime' => 30, 'session.lottery' => [0, 100]]);
    $expiredAt = now()->subMinutes(31)->startOfSecond();
    DB::table('sessions')->where('id', 'left-over')->update(['last_activity' => $expiredAt->timestamp]);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'activity']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'activity',
            fn (AssertableInertia $reload) => $reload->where('activity.sessions', []),
        ));

    $this->get(route('admin.users.show', $this->user))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('overview.last_seen.at', $expiredAt->utc()->toIso8601String()));
});

test('admin reads sessions from the configured connection and keeps them when blocking', function (): void {
    $defaultConnection = config()->string('database.default');
    config([
        'database.connections.admin_sessions' => config()->array("database.connections.{$defaultConnection}"),
        'session.driver' => 'database',
        'session.connection' => 'admin_sessions',
    ]);
    Schema::connection('admin_sessions')->create('sessions', function (Blueprint $table): void {
        $table->temporary();
        $table->string('id')->primary();
        $table->uuid('user_id')->nullable();
        $table->string('ip_address')->nullable();
        $table->text('user_agent')->nullable();
        $table->text('payload');
        $table->integer('last_activity');
    });
    $sessions = DB::connection('admin_sessions')->table('sessions');
    $sessions->insert(['id' => 'live', 'user_id' => $this->user->id, 'ip_address' => '203.0.113.9', 'payload' => '', 'last_activity' => now()->timestamp]);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'activity']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'activity',
            fn (AssertableInertia $reload) => $reload
                ->has('activity.sessions', 1)
                ->where('activity.sessions.0.ip', '203.0.113.9'),
        ));

    $this->post(route('admin.users.block.store', $this->user), ['reason' => 'Spam'])
        ->assertRedirect();

    expect($sessions->where('id', 'live')->exists())->toBeTrue()
        ->and(DB::table('sessions')->where('id', 'left-over')->exists())->toBeTrue();
});
