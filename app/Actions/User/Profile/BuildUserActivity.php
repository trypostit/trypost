<?php

declare(strict_types=1);

namespace App\Actions\User\Profile;

use App\Enums\Activity\LogName;
use App\Enums\Changelog\Reaction;
use App\Http\Resources\Admin\AdminActivityResource;
use App\Models\Activity;
use App\Models\ChangelogEntryView;
use App\Models\User;
use App\Support\Auth\DatabaseSession;
use Carbon\CarbonImmutable;

class BuildUserActivity
{
    public const int HISTORY_LIMIT = 50;

    /** @return array<string, mixed> */
    public static function execute(User $user): array
    {
        $history = Activity::query()
            ->inLog(LogName::Admin)
            ->forSubject($user)
            ->with('causer')
            ->latest()
            ->limit(self::HISTORY_LIMIT)
            ->get();

        $views = ChangelogEntryView::query()
            ->where('user_id', $user->id)
            ->with('entry:id,slug,title')
            ->latest()
            ->get();

        return [
            'history' => AdminActivityResource::collection($history)->resolve(),
            'sessions' => self::sessions($user),
            'changelog' => [
                'opened' => $views->count(),
                'liked' => $views->where('reaction', Reaction::Like)->count(),
                'disliked' => $views->where('reaction', Reaction::Dislike)->count(),
                'entries' => $views->map(fn (ChangelogEntryView $view): array => [
                    'id' => $view->entry->id,
                    'slug' => $view->entry->slug,
                    'title' => $view->entry->title,
                    'cover_url' => $view->entry->coverUrl(),
                    'viewed_at' => $view->created_at?->toIso8601String(),
                    'reaction' => $view->reaction?->value,
                ])->values()->all(),
            ],
        ];
    }

    /**
     * @return list<array{id: string, user_agent: ?string, ip: ?string, last_activity: string}>
     */
    public static function sessions(User $user): array
    {
        $activeSince = now()->subMinutes(config()->integer('session.lifetime'))->timestamp;

        return DatabaseSession::listForUser($user)
            ->filter(fn (object $session): bool => $session->last_activity >= $activeSince)
            ->map(fn (object $session): array => [
                'id' => hash('sha256', $session->id),
                'user_agent' => $session->user_agent,
                'ip' => $session->ip_address,
                'last_activity' => CarbonImmutable::createFromTimestampUTC($session->last_activity)->toIso8601String(),
            ])
            ->values()
            ->all();
    }
}
