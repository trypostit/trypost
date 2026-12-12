<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Analytics\UpdateChannelXAnalytics;
use App\Http\Requests\App\Channel\UpdateChannelXAnalyticsRequest;
use App\Models\SocialAccount;
use Illuminate\Http\Response;

class ChannelXAnalyticsController extends Controller
{
    public function update(UpdateChannelXAnalyticsRequest $request, SocialAccount $account, UpdateChannelXAnalytics $updateChannelXAnalytics): Response
    {
        $updateChannelXAnalytics->execute($account, $request->boolean('enabled'), $request->user());

        return response()->noContent();
    }
}
