<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Inbox;

use App\Actions\Inbox\ListInboxMessages;
use App\Dto\Inbox\ChannelSelection;
use App\Dto\Inbox\InboxFilters;
use App\Enums\Inbox\InboxDateRange;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\PostsFilter;
use App\Enums\Inbox\Sort;
use App\Enums\Inbox\StatusFilter;
use App\Features\Inbox;
use App\Http\Resources\Api\InboxMessageResource;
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
#[Description('List the inbound messages of the current workspace\'s inbox as threads, one tab at a time: one row per top-level message (a comment, a review, a mention or a direct message), with its replies in thread and its conversation. A thread is listed when its top-level message or any message under it matches status and range, so an unanswered follow-up under an answered comment is found by status unanswered. Messages the network removed are left out. Which networks show depends on what this TryPost install turned on and on what each channel granted when it connected: comments on Facebook, Instagram, Threads, YouTube, Bluesky, Mastodon and X, reviews on Google Business, mentions on Facebook, Instagram, Threads, Bluesky, Mastodon and X, direct messages on Instagram, Facebook Messenger, Bluesky, Mastodon (private mentions) and X. Defaults: tab comments, status all, sort unanswered_first (threads whose conversation has something unanswered first, then the newest), range 12m, every channel. Each message has id (the message_id the reply, resolve, unresolve and retry tools take), conversation_id, parent_id, root_id, direction (inbound from people, outbound from the channel), author, body, media, platform_url, platform_created_at, is_open (inbound and not answered, resolved or removed yet), answered_at, resolved_at, accepts_replies and, on what the channel sent, delivery_status (sending, sent or failed), delivery_error and delivery_error_code (why it failed), can_retry and sent_by (the member who sent it); a direct message adds content and reactions, a Google Business review reply adds review_reply_state (pending, approved or rejected) and rejection_reason. Any member of the workspace can list. Paginated with the app page size: pass page; the response carries total, per_page, current_page and last_page.')]
class ListInboxMessagesTool extends Tool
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
            'channels' => ['sometimes', 'nullable', 'array'],
            'channels.*' => ['bail', 'string', 'uuid', Rule::exists('social_accounts', 'id')->where('workspace_id', $workspace->id)->whereIn('platform', app(InboxDrivers::class)->networkValues())],
            'status' => ['sometimes', Rule::enum(StatusFilter::class)],
            'sort' => ['sometimes', Rule::enum(Sort::class)],
            'range' => ['sometimes', Rule::enum(InboxDateRange::class)],
            'tab' => ['sometimes', Rule::enum(InboxTab::class)],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $filters = new InboxFilters(
            channels: ChannelSelection::requested((array) data_get($validated, 'channels', [])),
            status: StatusFilter::tryFrom((string) data_get($validated, 'status')) ?? StatusFilter::DEFAULT,
            sort: Sort::tryFrom((string) data_get($validated, 'sort')) ?? Sort::DEFAULT,
            range: InboxDateRange::tryFrom((string) data_get($validated, 'range')) ?? InboxDateRange::DEFAULT,
            tab: InboxTab::tryFrom((string) data_get($validated, 'tab')) ?? InboxTab::DEFAULT,
            posts: PostsFilter::DEFAULT,
        );

        $messages = ListInboxMessages::execute($workspace, $filters)
            ->paginate((int) config('app.pagination.default'), page: (int) data_get($validated, 'page', 1));

        return Response::structured([
            'messages' => InboxMessageResource::collection($messages->items())->resolve(),
            'total' => $messages->total(),
            'per_page' => $messages->perPage(),
            'current_page' => $messages->currentPage(),
            'last_page' => $messages->lastPage(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'channels' => $schema->array()->items($schema->string()->format('uuid'))->description('Only these channels: social account ids (UUIDs) from list-social-accounts-tool, of the current workspace and on a network with an inbox; any other id is refused. Leave it out for every channel.'),
            'status' => $schema->string()->enum(collect(StatusFilter::cases())->pluck('value')->all())->default(StatusFilter::DEFAULT->value)->description('all (the default), unanswered (a message of the thread nobody answered or resolved yet), answered (an answered message) or resolved (a resolved message).'),
            'sort' => $schema->string()->enum(collect(Sort::cases())->pluck('value')->all())->default(Sort::DEFAULT->value)->description('unanswered_first (the default: threads whose conversation has something unanswered first, then the newest), newest or oldest (by when the top-level message was posted).'),
            'range' => $schema->string()->enum(collect(InboxDateRange::cases())->pluck('value')->all())->default(InboxDateRange::DEFAULT->value)->description('Only threads with a message posted in the last 7 days (7d), 30 days (30d), 6 months (6m) or 12 months (12m, the default).'),
            'tab' => $schema->string()->enum(collect(InboxTab::cases())->pluck('value')->all())->default(InboxTab::DEFAULT->value)->description('Which inbox tab: comments (comments on the channels\' posts and Google Business reviews, the default), mentions (posts by other accounts that mention a channel) or messages (direct messages, one conversation per person).'),
            'page' => $schema->integer()->min(1)->default(1)->description('Page number, from 1.'),
        ];
    }
}
