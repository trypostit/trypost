<?php

declare(strict_types=1);

namespace App\Enums\Inbox;

/**
 * @see https://developers.facebook.com/docs/graph-api/webhooks/getting-started
 */
enum MetaWebhookObject: string
{
    case Page = 'page';
    case Instagram = 'instagram';
}
