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
#[Description('List the inbound comments of the current workspace\'s inbox, one row per top-level comment, with its replies. Filter by channels (one or more channels), status (all, unanswered, answered, resolved), sort and range. Pass tab=mentions for posts by other accounts that mention a channel, or tab=messages for the inbound direct messages. Paginated with the app page size: pass page; the response carries total, per_page, current_page and last_page.')]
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
            'channels' => $schema->array()->items($schema->string())->description('Only comments of these channels (social account UUIDs of the current workspace, on a network with an inbox; any other id is refused). Leave it out for every channel.'),
            'status' => $schema->string()->enum(collect(StatusFilter::cases())->pluck('value')->all())->description('Which comments to list.'),
            'sort' => $schema->string()->enum(collect(Sort::cases())->pluck('value')->all())->description('Sort order.'),
            'range' => $schema->string()->enum(collect(InboxDateRange::cases())->pluck('value')->all())->description('Only comments with activity in this range.'),
            'tab' => $schema->string()->enum(collect(InboxTab::cases())->pluck('value')->all())->description('comments (comments and reviews, the default), mentions (posts by other accounts that mention a channel) or messages (direct messages, one conversation per person).'),
            'page' => $schema->integer()->description('Page number.'),
        ];
    }
}
