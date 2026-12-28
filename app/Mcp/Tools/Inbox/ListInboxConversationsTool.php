<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Inbox;

use App\Actions\Inbox\ListInboxConversations;
use App\Dto\Inbox\ChannelSelection;
use App\Dto\Inbox\InboxFilters;
use App\Enums\Inbox\InboxDateRange;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\PostsFilter;
use App\Enums\Inbox\Sort;
use App\Enums\Inbox\StatusFilter;
use App\Features\Inbox;
use App\Http\Resources\Api\InboxConversationResource;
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
#[Description('List the inbox conversations of the current workspace, one tab at a time. tab comments (the default) lists one conversation per post of a channel that got comments and one per Google Business review, tab mentions one per post by another account that mentions a channel, tab messages one per person who sent a direct message. Which networks show depends on what this TryPost install turned on and on what each channel granted when it connected: comments on Facebook, Instagram, Threads, YouTube, Bluesky, Mastodon and X, reviews on Google Business, mentions on Facebook, Instagram, Threads, Bluesky, Mastodon and X, direct messages on Instagram, Facebook Messenger, Bluesky, Mastodon (private mentions) and X. Defaults: status all, sort unanswered_first (conversations with something unanswered first, then the most recent activity first), range 12m, every channel. On the comments tab, posts=all lists every published post of the channels instead, commented or not. Each conversation has id (the conversation_id the other inbox tools take), kind (comment, review, mention or direct_message), channel, subject (the post, review or mentioning post it is about), post_id, post, participant, rating (a review\'s stars), open_count (inbound messages nobody answered or resolved yet), message_count, inbound_count, last_message_at and last_inbound_at; a direct message conversation adds last_message, is_resolved, reply_window_ends_at (when the network stops accepting an answer; null when it has no time limit) and can_send_message (whether the caller can send a message now). Read one with get-inbox-conversation-tool; answer a comment, review or mention with reply-to-inbox-message-tool and a direct message with send-inbox-direct-message-tool. Any member of the workspace can list. Paginated with the app page size: pass page; the response carries total, per_page, current_page and last_page.')]
class ListInboxConversationsTool extends Tool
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
            'posts' => ['sometimes', Rule::enum(PostsFilter::class)],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $filters = new InboxFilters(
            channels: ChannelSelection::requested((array) data_get($validated, 'channels', [])),
            status: StatusFilter::tryFrom((string) data_get($validated, 'status')) ?? StatusFilter::DEFAULT,
            sort: Sort::tryFrom((string) data_get($validated, 'sort')) ?? Sort::DEFAULT,
            range: InboxDateRange::tryFrom((string) data_get($validated, 'range')) ?? InboxDateRange::DEFAULT,
            tab: InboxTab::tryFrom((string) data_get($validated, 'tab')) ?? InboxTab::DEFAULT,
            posts: PostsFilter::tryFrom((string) data_get($validated, 'posts')) ?? PostsFilter::DEFAULT,
        );

        $conversations = ListInboxConversations::paginate($workspace, $filters, $filters->tab->conversationKinds(), page: (int) data_get($validated, 'page', 1));

        return Response::structured([
            'conversations' => InboxConversationResource::collection($conversations->items())->resolve(),
            'total' => $conversations->total(),
            'per_page' => $conversations->perPage(),
            'current_page' => $conversations->currentPage(),
            'last_page' => $conversations->lastPage(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'channels' => $schema->array()->items($schema->string()->format('uuid'))->description('Only these channels: social account ids (UUIDs) from list-social-accounts-tool, of the current workspace and on a network with an inbox; any other id is refused. Leave it out for every channel.'),
            'status' => $schema->string()->enum(collect(StatusFilter::cases())->pluck('value')->all())->default(StatusFilter::DEFAULT->value)->description('all (the default), unanswered (has an inbound message nobody answered or resolved yet), answered (has an answered inbound message) or resolved (has a resolved inbound message).'),
            'sort' => $schema->string()->enum(collect(Sort::cases())->pluck('value')->all())->default(Sort::DEFAULT->value)->description('unanswered_first (the default: conversations with something unanswered first, then the most recent activity first), newest or oldest (by last activity).'),
            'range' => $schema->string()->enum(collect(InboxDateRange::cases())->pluck('value')->all())->default(InboxDateRange::DEFAULT->value)->description('Only conversations whose last message is within the last 7 days (7d), 30 days (30d), 6 months (6m) or 12 months (12m, the default).'),
            'tab' => $schema->string()->enum(collect(InboxTab::cases())->pluck('value')->all())->default(InboxTab::DEFAULT->value)->description('Which inbox tab: comments (comments on the channels\' posts and Google Business reviews, the default), mentions (posts by other accounts that mention a channel) or messages (direct messages, one conversation per person).'),
            'posts' => $schema->string()->enum(collect(PostsFilter::cases())->pluck('value')->all())->default(PostsFilter::DEFAULT->value)->description('Comments tab only: commented (the default) lists the conversations; all lists every published post of the channels on a network with comments, including posts nobody has commented on yet (those come back with id null, their post_id and zero counts). Honours channels, range and sort; status does not apply.'),
            'page' => $schema->integer()->min(1)->default(1)->description('Page number, from 1.'),
        ];
    }
}
