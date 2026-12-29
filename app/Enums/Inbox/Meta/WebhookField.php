<?php

declare(strict_types=1);

namespace App\Enums\Inbox\Meta;

/**
 * The fields the inbox reads from a Page or Instagram webhook's `changes` and
 * from a Threads webhook's `values`.
 */
enum WebhookField: string
{
    case Feed = 'feed';
    case Mention = 'mention';
    case Mentions = 'mentions';
    case Comments = 'comments';
    case LiveComments = 'live_comments';
    case Replies = 'replies';
    case Delete = 'delete';
}
