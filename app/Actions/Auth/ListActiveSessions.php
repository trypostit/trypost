<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\Auth\DatabaseSession;
use Carbon\CarbonImmutable;

class ListActiveSessions
{
    /**
     * The user's live sessions, most recently active first. Only the database
     * session driver keeps them, so any other driver lists none. A session id
     * is its cookie, so the page only ever gets its hash.
     *
     * @return list<array{id: string, user_agent: ?string, ip: ?string, last_active: string, is_current: bool}>
     */
    public static function execute(User $user, ?string $currentSessionId = null): array
    {
        $activeSince = now()->subMinutes(config()->integer('session.lifetime'))->timestamp;

        return DatabaseSession::listForUser($user)
            ->filter(fn (object $session): bool => $session->last_activity >= $activeSince)
            ->map(fn (object $session): array => [
                'id' => hash('sha256', $session->id),
                'user_agent' => $session->user_agent,
                'ip' => $session->ip_address,
                'last_active' => CarbonImmutable::createFromTimestampUTC($session->last_activity)->toIso8601String(),
                'is_current' => $session->id === $currentSessionId,
            ])
            ->values()
            ->all();
    }
}
