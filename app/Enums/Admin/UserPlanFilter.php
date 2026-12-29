<?php

declare(strict_types=1);

namespace App\Enums\Admin;

enum UserPlanFilter: string
{
    case Any = 'any';
    case WithPlan = 'with_plan';
    case NoPlan = 'no_plan';
    case MustReviewChannels = 'must_review_channels';
}
