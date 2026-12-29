<?php

declare(strict_types=1);

namespace App\Http\Resources\App;

use App\Actions\Inbox\ListInboxCannedResponses;
use App\Models\InboxCannedResponse;
use App\Models\Workspace;
use App\Support\Inertia\LazilyKeyedOnceProp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

class InboxCannedResponsesResource
{
    /**
     * The workspace's canned responses for the inbox pickers, sent once and again
     * only when one of them is created, changed or deleted.
     */
    public static function once(Workspace $workspace): LazilyKeyedOnceProp
    {
        return new LazilyKeyedOnceProp(
            fn (): array => self::make($workspace),
            fn (): string => self::key($workspace),
        );
    }

    /**
     * @return list<array{id: string, name: string, content: string}>
     */
    public static function make(Workspace $workspace): array
    {
        return ListInboxCannedResponses::execute($workspace)
            ->get(['id', 'name', 'content', 'created_at'])
            ->map(fn (InboxCannedResponse $cannedResponse): array => $cannedResponse->only(['id', 'name', 'content']))
            ->values()
            ->all();
    }

    public static function key(Workspace $workspace): string
    {
        $aggregates = Workspace::query()
            ->whereKey($workspace->id)
            ->select('workspaces.id')
            ->withCount(['inboxCannedResponses' => fn (Builder $query): Builder => $query->withTrashed()])
            ->withMax(['inboxCannedResponses' => fn (Builder $query): Builder => $query->withTrashed()], 'updated_at')
            ->toBase()
            ->first();

        $version = hash('xxh128', json_encode([
            data_get($aggregates, 'inbox_canned_responses_count'),
            data_get($aggregates, 'inbox_canned_responses_max_updated_at'),
            Cache::get(self::versionKey($workspace->id), 0),
        ]));

        return "inbox-canned-responses:{$workspace->id}:{$version}";
    }

    public static function bumpVersion(string $workspaceId): void
    {
        $key = self::versionKey($workspaceId);

        Cache::add($key, 0);
        Cache::increment($key);
    }

    private static function versionKey(string $workspaceId): string
    {
        return "inbox-canned-responses:version:{$workspaceId}";
    }
}
