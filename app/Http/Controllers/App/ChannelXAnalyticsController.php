<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Analytics\ToggleXAnalytics;
use App\Http\Requests\App\Channel\UpdateChannelXAnalyticsRequest;
use App\Http\Resources\App\SocialAccountResource;
use App\Models\SocialAccount;

class ChannelXAnalyticsController extends Controller
{
    public function update(UpdateChannelXAnalyticsRequest $request, SocialAccount $account, ToggleXAnalytics $toggleXAnalytics): SocialAccountResource
    {
        $toggleXAnalytics->execute($account, $request->boolean('enabled'), $request->user());

        return SocialAccountResource::make($account->refresh());
    }
}
