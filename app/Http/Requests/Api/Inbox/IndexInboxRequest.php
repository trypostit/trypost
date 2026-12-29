<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Inbox;

use App\Dto\Inbox\ChannelSelection;
use App\Dto\Inbox\InboxFilters;
use App\Enums\Inbox\InboxDateRange;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\PostsFilter;
use App\Enums\Inbox\Sort;
use App\Enums\Inbox\StatusFilter;
use App\Services\Inbox\InboxDrivers;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexInboxRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'channels' => ['sometimes', 'nullable', 'array'],
            'channels.*' => ['bail', 'uuid', Rule::exists('social_accounts', 'id')->where('workspace_id', $this->user()->current_workspace_id)->whereIn('platform', app(InboxDrivers::class)->networkValues())],
            'status' => ['sometimes', Rule::enum(StatusFilter::class)],
            'sort' => ['sometimes', Rule::enum(Sort::class)],
            'range' => ['sometimes', Rule::enum(InboxDateRange::class)],
            'tab' => ['sometimes', Rule::enum(InboxTab::class)],
            'posts' => ['sometimes', Rule::enum(PostsFilter::class)],
        ];
    }

    public function filters(): InboxFilters
    {
        return new InboxFilters(
            channels: ChannelSelection::requested((array) $this->validated('channels')),
            status: $this->enum('status', StatusFilter::class) ?? StatusFilter::DEFAULT,
            sort: $this->enum('sort', Sort::class) ?? Sort::DEFAULT,
            range: $this->enum('range', InboxDateRange::class) ?? InboxDateRange::DEFAULT,
            tab: $this->enum('tab', InboxTab::class) ?? InboxTab::DEFAULT,
            posts: $this->enum('posts', PostsFilter::class) ?? PostsFilter::DEFAULT,
        );
    }
}
