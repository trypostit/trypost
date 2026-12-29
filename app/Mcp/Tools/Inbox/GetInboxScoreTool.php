<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Inbox;

use App\Actions\Inbox\CalculateInboxScore;
use App\Dto\Inbox\ChannelSelection;
use App\Enums\Inbox\InboxDateRange;
use App\Features\Inbox;
use App\Http\Resources\Api\InboxScoreResource;
use App\Mcp\Attributes\RequiresFeature;
use App\Mcp\Concerns\AuthorizesMcpTool;
use App\Mcp\Concerns\RegistersWithRequiredFeature;
use App\Models\Workspace;
use App\Services\Inbox\InboxDrivers;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[RequiresFeature(Inbox::class)]
#[IsReadOnly(true)]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
#[Description('Get the comment score of the current workspace\'s inbox: how it answered the comments and reviews of a period, by default the last 7 days (whole days of the user\'s time zone, today included). score (0-100) weighs response_rate (50%, answered comments over comments, capped at 20% for 1-4 comments and 60% for 5-9), response_speed (30%, 100% for a first reply within 2 hours, down to 0% at 48 hours) and consistency (20%, days with comments that got a reply the same day). level names the score: getting_started (up to 20), finding_your_voice (up to 40), replying_regularly (up to 60), conversing_consistently (up to 80) or community_champion. Also returns comments_count, answered_count, range, window_days, starts_at, ends_at and timezone. Mentions and direct messages do not count. score, level and the three metrics are null when no comment arrived in the period. The result is cached for 10 minutes. Pass range for another period and channels for some channels only. Any member of the workspace can read it.')]
class GetInboxScoreTool extends Tool
{
    use AuthorizesMcpTool;
    use RegistersWithRequiredFeature;

    public function handle(Request $request): Response|ResponseFactory
    {
        $workspace = $this->authorizeCurrentWorkspace($request, 'createPost');

        if (! $workspace instanceof Workspace) {
            return $workspace;
        }

        $validated = $request->validate([
            'range' => ['sometimes', 'nullable', Rule::enum(InboxDateRange::class)],
            'channels' => ['sometimes', 'nullable', 'array'],
            'channels.*' => ['bail', 'string', 'uuid', Rule::exists('social_accounts', 'id')->where('workspace_id', $workspace->id)->whereIn('platform', app(InboxDrivers::class)->networkValues())],
        ]);

        $channels = ChannelSelection::requested((array) data_get($validated, 'channels', []));
        $range = InboxDateRange::tryFrom((string) data_get($validated, 'range')) ?? InboxDateRange::DEFAULT;

        return Response::structured(
            InboxScoreResource::make(CalculateInboxScore::cached($workspace, $request->user(), $channels, $range))->resolve(),
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'range' => $schema->string()->enum(collect(InboxDateRange::cases())->pluck('value')->all())->default(InboxDateRange::DEFAULT->value)->description('The period scored: the last 7 days (7d, the default), 30 days (30d), 6 months (6m) or 12 months (12m).'),
            'channels' => $schema->array()->items($schema->string()->format('uuid'))->description('Only the comments of these channels: social account ids (UUIDs) from list-social-accounts-tool, of the current workspace and on a network with an inbox; any other id is refused. Leave it out for every channel.'),
        ];
    }
}
