<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use App\Enums\Inbox\InboxDateRange;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\PostsFilter;
use App\Enums\Inbox\Sort;
use App\Enums\Inbox\StatusFilter;

final readonly class InboxFilters
{
    public function __construct(
        public ChannelSelection $channels,
        public StatusFilter $status,
        public Sort $sort,
        public InboxDateRange $range,
        public InboxTab $tab,
        public PostsFilter $posts,
    ) {}

    public function onChannelPage(string $channelId): self
    {
        return new self(ChannelSelection::ownPage($channelId), $this->status, $this->sort, $this->range, $this->tab, $this->posts);
    }

    public function onTab(InboxTab $tab): self
    {
        return new self($this->channels, $this->status, $this->sort, $this->range, $tab, $this->posts);
    }

    /**
     * "Show all posts" lists the posts of the Comments tab, including those
     * nobody commented on yet; it means nothing on the other tabs.
     */
    public function listsAllPosts(): bool
    {
        return $this->posts === PostsFilter::All && $this->tab === InboxTab::Comments;
    }
}
