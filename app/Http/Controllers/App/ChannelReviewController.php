<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Billing\ApplyChannelCount;
use App\Actions\SocialAccount\DisconnectChannel;
use App\Enums\PostHog\ChannelBillingEvent;
use App\Exceptions\Billing\ChannelChargeRefused;
use App\Exceptions\Post\QueueBusyException;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\Billing\RemoveReviewedChannelsRequest;
use App\Http\Requests\App\Billing\ReviewChannelsRequest;
use App\Http\Resources\App\Billing\ReviewedWorkspaceResource;
use App\Jobs\Billing\ShrinkChannelQuantity;
use App\Models\Account;
use App\Models\SocialAccount;
use App\Support\Admin\Impersonation;
use App\Support\Billing\TrackChannelBilling;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ChannelReviewController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $account = $user->account;

        if (! $account->mustReviewChannels()) {
            return redirect()->route('app.billing.index');
        }

        $workspaces = $account->workspaces()
            ->whereHas('socialAccounts')
            ->with(['socialAccounts' => fn (HasMany $query): HasMany => $query->oldest()->oldest('id')])
            ->orderBy('name')
            ->get();

        return Inertia::render('app/billing/ChannelsReview', [
            'included' => $account->includedChannels(),
            'channelCount' => $account->billableChannelCount(),
            'canAct' => $user->isAccountOwner() && ! Impersonation::isActive(),
            'ownerName' => $account->owner->name,
            'workspaces' => ReviewedWorkspaceResource::collection($workspaces)->resolve($request),
        ]);
    }

    public function move(ReviewChannelsRequest $request, ApplyChannelCount $applyChannelCount): RedirectResponse
    {
        $account = $request->user()->account;

        if (! $account->mustReviewChannels()) {
            return redirect()->route('app.billing.index');
        }

        $channels = $account->billableChannelCount();

        try {
            $applyChannelCount->execute($account, $channels);
        } catch (ChannelChargeRefused) {
            return back()->withErrors(['channels' => __('billing.channels.errors.move_refused')]);
        }

        TrackChannelBilling::capture($account, ChannelBillingEvent::ReviewMoved, ['channels' => $channels]);

        return redirect()->route('app.billing.index');
    }

    public function destroy(RemoveReviewedChannelsRequest $request, DisconnectChannel $disconnectChannel): RedirectResponse
    {
        $channels = SocialAccount::query()->whereKey($request->validated('channels'))->get();

        try {
            $channels->each(fn (SocialAccount $channel) => $disconnectChannel->execute($channel));
        } catch (QueueBusyException $exception) {
            return back()->withErrors(['channels' => $exception->getMessage()]);
        } finally {
            ShrinkChannelQuantity::queueFor($request->user()->account_id);
        }

        TrackChannelBilling::capture($request->user()->account, ChannelBillingEvent::ReviewReduced, ['removed' => $channels->count()]);

        return redirect()->route('app.billing.channels.review');
    }

    public function cancel(ReviewChannelsRequest $request): RedirectResponse
    {
        $account = $request->user()->account;

        if (! $account->mustReviewChannels()) {
            return redirect()->route('app.billing.index');
        }

        TrackChannelBilling::capture($account, ChannelBillingEvent::ReviewCancelled, ['channels' => $account->billableChannelCount()]);

        return redirect()->away($account->billingPortalUrl(route('app.billing.index'), [
            'configuration' => config('services.stripe.portal_cancel_now'),
            'flow_data' => [
                'type' => 'subscription_cancel',
                'subscription_cancel' => [
                    'subscription' => $account->subscription(Account::SUBSCRIPTION_NAME)->stripe_id,
                ],
            ],
        ]));
    }
}
