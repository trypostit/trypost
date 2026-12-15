<?php

declare(strict_types=1);

namespace App\Enums\Threads;

/**
 * @see https://developers.facebook.com/docs/threads/troubleshooting#publishing-does-not-return-a-media-id
 */
enum ContainerStatus: string
{
    case Expired = 'EXPIRED';
    case Error = 'ERROR';
    case Finished = 'FINISHED';
    case InProgress = 'IN_PROGRESS';
    case Published = 'PUBLISHED';
}
