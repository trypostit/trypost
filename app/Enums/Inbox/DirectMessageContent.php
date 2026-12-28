<?php

declare(strict_types=1);

namespace App\Enums\Inbox;

enum DirectMessageContent: string
{
    case SharedPost = 'shared_post';
    case StoryReply = 'story_reply';
    case StoryMention = 'story_mention';
    case Attachment = 'attachment';
    case Unsupported = 'unsupported';
}
