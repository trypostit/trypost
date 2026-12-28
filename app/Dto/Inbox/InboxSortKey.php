<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use App\Models\InboxConversation;
use Illuminate\Database\Eloquent\Builder;

final readonly class InboxSortKey
{
    /**
     * @param  string|Builder<InboxConversation>  $column  a column of the message, or the conversation's value as a subquery
     * @param  mixed  $value  the row's own value of the key: a time, a count or an id
     */
    public function __construct(
        public string|Builder $column,
        public string $operator,
        public mixed $value,
    ) {}
}
