<?php

declare(strict_types=1);

namespace App\Actions\Admin\User\Profile;

use App\Actions\Auth\ListActiveSessions;
use App\Enums\Changelog\Reaction;
use App\Actions\Admin\RecordAction;
use App\Http\Resources\Admin\AdminActivityResource;
use App\Models\Activity;
use App\Models\ChangelogEntryView;
use App\Models\User;

class BuildActivity
{
    public const int HISTORY_LIMIT = 50;

    /** @return array<string, mixed> */
    public static function execute(User $user): array
    {
        $history = Activity::query()
            ->inLog(RecordAction::LOG)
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
            'sessions' => ListActiveSessions::execute($user),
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
}
