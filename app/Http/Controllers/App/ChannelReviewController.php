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
use App\Models\Account;
use App\Models\SocialAccount;
use App\Support\Billing\TrackChannelBilling;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ChannelReviewController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();
        $account = $user->account;
        $canAct = $user->can('changeChannelBilling', $account);

        return Inertia::render('app/billing/ChannelsReview', [
            'included' => $account->includedChannels(),
            'channelCount' => $account->billableChannelCount(),
            'canAct' => $canAct,
            'ownerName' => $account->owner->name,
            'workspaces' => $this->reviewedWorkspaces($request, $account, $canAct),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function reviewedWorkspaces(Request $request, Account $account, bool $canAct): array
    {
        if (! $canAct) {
            return [];
        }

        $workspaces = $account->workspaces()
            ->whereHas('socialAccounts')
            ->with(['socialAccounts' => fn (HasMany $query): HasMany => $query->reorder()->oldest()->oldest('id')])
            ->orderBy('name')
            ->get();

        return ReviewedWorkspaceResource::collection($workspaces)->resolve($request);
    }

    public function move(ReviewChannelsRequest $request, ApplyChannelCount $applyChannelCount): RedirectResponse
    {
        $account = $request->user()->account;

        $channels = $account->billableChannelCount();

        try {
            $applyChannelCount->movePlan($account);
        } catch (ChannelChargeRefused $refusal) {
            return back()->withErrors(['channels' => $refusal->moveMessage()]);
        }

        TrackChannelBilling::capture($account, ChannelBillingEvent::ReviewMoved, ['channels' => $channels]);

        return redirect()->route('app.billing.index');
    }

    public function destroy(RemoveReviewedChannelsRequest $request, DisconnectChannel $disconnectChannel): RedirectResponse
    {
        $channels = SocialAccount::query()->whereKey($request->validated('channels'))->get();

        try {
            $channels->each(fn (SocialAccount $channel) => $disconnectChannel->execute($channel, $request->user()));
        } catch (QueueBusyException $exception) {
            return back()->withErrors(['channels' => $exception->getMessage()]);
        }

        TrackChannelBilling::capture($request->user()->account, ChannelBillingEvent::ReviewReduced, ['removed' => $channels->count()]);

        return redirect()->route('app.billing.channels.review');
    }

    public function cancel(ReviewChannelsRequest $request): SymfonyResponse
    {
        $account = $request->user()->account;

        TrackChannelBilling::capture($account, ChannelBillingEvent::ReviewCancelled, ['channels' => $account->billableChannelCount()]);

        return Inertia::location($account->billingPortalUrl(route('app.billing.index'), [
            'configuration' => config('cashier.portal_cancel_now'),
            'flow_data' => [
                'type' => 'subscription_cancel',
                'subscription_cancel' => [
                    'subscription' => $account->subscription(Account::SUBSCRIPTION_NAME)->stripe_id,
                ],
            ],
        ]));
    }
}
