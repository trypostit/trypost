<?php

declare(strict_types=1);

namespace App\Enums\Inbox\Meta;

/**
 * @see https://developers.facebook.com/docs/graph-api/webhooks/getting-started
 */
enum WebhookObject: string
{
    case Page = 'page';
    case Instagram = 'instagram';
}
