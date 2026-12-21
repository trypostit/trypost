<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\Billing\ChannelAllowance;
use App\Http\Controllers\Controller;
use App\Http\Resources\App\Billing\ChannelConnectCheckResource;
use App\Support\Admin\Impersonation;
use Illuminate\Http\Request;

class ChannelConnectCheckController extends Controller
{
    public function store(Request $request): ChannelConnectCheckResource
    {
        $user = $request->user();
        $workspace = $user->currentWorkspace;

        $this->authorize('manageAccounts', $workspace);

        $account = $workspace->account;

        return new ChannelConnectCheckResource([
            'allowed' => $account->channelAllowance(1) !== ChannelAllowance::MovePlan,
            'can_move' => $user->can('manageBilling', $account) && ! Impersonation::isActive(),
            'owner_name' => $account->owner->name,
            'channels' => $account->billableChannelCount() + 1,
            'included' => $account->includedChannels(),
        ]);
    }
}
