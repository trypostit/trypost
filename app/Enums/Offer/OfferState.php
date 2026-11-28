<?php

declare(strict_types=1);

namespace App\Enums\Offer;

enum OfferState: string
{
    case Scheduled = 'scheduled';

    case Live = 'live';

    case Full = 'full';

    case Ended = 'ended';
}
