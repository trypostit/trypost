<?php

declare(strict_types=1);

namespace App\Enums\LinkedIn;

/**
 * Processing statuses of a video or document uploaded to LinkedIn.
 *
 * @see https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/videos-api
 * @see https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/documents-api
 */
enum AssetStatus: string
{
    case WaitingUpload = 'WAITING_UPLOAD';
    case Processing = 'PROCESSING';
    case Available = 'AVAILABLE';
    case ProcessingFailed = 'PROCESSING_FAILED';
}
