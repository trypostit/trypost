<?php

declare(strict_types=1);

namespace App\Enums\Mastodon;

/**
 * @see https://docs.joinmastodon.org/methods/statuses/#create
 */
enum Visibility: string
{
    case Public = 'public';
    case Unlisted = 'unlisted';
    case Private = 'private';
}
