<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Billing\ChangePlan;
use App\Actions\Billing\Invoice\ListAccountPayments;
use App\Actions\Billing\ListAccountCards;
use App\Actions\Billing\PreviewChannelCharge;
use App\Actions\Billing\ShowSubscriptionDiscount;
use App\Dto\Billing\ChannelCharge;
use App\Enums\Billing\CheckoutOrigin;
use App\Enums\Billing\Interval;
use App\Http\Controllers\Concerns\LoadsTabProps;
use App\Http\Requests\App\Billing\ChangePlanRequest;
use App\Http\Resources\App\ChannelChargeResource;
use App\Http\Resources\App\PaymentResource;
use App\Http\Resources\App\PlanResource;
use App\Http\Resources\App\WalletResource;
use App\Models\Account;
use App\Models\Plan;
use App\Models\Subscription;
use App\Support\Wallet\WalletBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class BillingController extends Controller
{
    use LoadsTabProps;

    public function subscribe(): RedirectResponse
    {
        return redirect()->route('app.welcome.plan');
    }

    public function processing(Request $request): Response|RedirectResponse
    {
        if (config('trypost.self_hosted')) {
            return redirect()->route('app.calendar');
        }

        $account = $request->user()->accountOrFail();
        $returnsToBilling = $request->query('from') === CheckoutOrigin::Billing->value;

        return Inertia::render('app/billing/Processing', [
            'ready' => $returnsToBilling ? $account->planMatchesSubscription() : $account->hasAppAccess(),
            'returnsToBilling' => $returnsToBilling,
        ]);
    }

    public function index(Request $request): Response|RedirectResponse
    {
        if (config('trypost.self_hosted')) {
            return redirect()->route('app.calendar');
        }

        $account = $request->user()->account;

        abort_unless($request->user()->isAccountOwner(), SymfonyResponse::HTTP_FORBIDDEN);

        $subscription = $account->validSubscription();

        return Inertia::render('app/settings/account/Billing', [
            'tab' => $request->string('tab')->toString(),
            'hasSubscription' => filled($subscription),
            'onTrial' => $account->isOnTrial(),
            'trialEndsAt' => $account->activeTrialEndsAt(),
            'subscription' => $subscription?->only(['stripe_status', 'ends_at']),
            'plan' => transform($account->plan, fn (Plan $plan): array => PlanResource::make($plan)->resolve()),
            'workspaceCount' => $account->workspaces()->count(),
            'channels' => [
                'connected' => $account->billableChannelCount(),
                'included' => $account->includedChannels(),
                'bills_extra' => (bool) $account->plan?->bills_extra_channels,
            ],
            ...$this->channelPriceProp($account, $subscription),
            'paymentMethods' => fn (): array => ListAccountCards::execute($account, $subscription),
            'discount' => fn (): ?array => ShowSubscriptionDiscount::execute($account, $subscription),
            'wallet' => fn (): ?array => $this->wallet($account),
            'returnedFromTopUp' => $request->boolean('topped_up'),
            ...$this->tabScrollProps($request, [
                'payments' => fn (): AnonymousResourceCollection => PaymentResource::collection(ListAccountPayments::execute($account)),
            ]),
        ]);
    }

    public function changePlan(ChangePlanRequest $request, ChangePlan $changePlan): SymfonyResponse
    {
        if (config('trypost.self_hosted')) {
            return redirect()->route('app.calendar');
        }

        return $changePlan->execute(
            $request->user()->account,
            Plan::active()->findOrFail($request->validated('plan_id')),
            Interval::from($request->validated('interval')),
        );
    }

    /**
     * Subscribe now on billing: a generic trial subscribes to its plan's
     * monthly price, or to the per-channel plan once its own was archived.
     */
    public function checkout(Request $request, ChangePlan $changePlan): SymfonyResponse
    {
        if (config('trypost.self_hosted')) {
            return redirect()->route('app.calendar');
        }

        $account = $request->user()->accountOrFail();

        if ($account->subscribed(Account::SUBSCRIPTION_NAME)) {
            return redirect()->route('app.billing.index');
        }

        $plan = Plan::active()->find($account->plan_id) ?? Plan::perChannel();

        return $changePlan->execute($account, $plan, Interval::Monthly);
    }

    public function portal(Request $request): RedirectResponse
    {
        if (config('trypost.self_hosted')) {
            return redirect()->route('app.calendar');
        }

        $account = $request->user()->account;

        abort_unless($request->user()->isAccountOwner(), SymfonyResponse::HTTP_FORBIDDEN);

        return $account->redirectToBillingPortal(
            route('app.billing.index')
        );
    }

    /**
     * @return array<string, DeferProp>
     */
    private function channelPriceProp(Account $account, ?Subscription $subscription): array
    {
        if (blank($subscription) || ! $account->plan?->bills_extra_channels) {
            return [];
        }

        return [
            'channelCharge' => Inertia::defer(fn (): ?array => transform(
                app(PreviewChannelCharge::class)->execute($account, $account->billableChannelCount()),
                fn (ChannelCharge $charge): array => ChannelChargeResource::make($charge)->resolve(),
            )),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function wallet(Account $account): ?array
    {
        if (! WalletBilling::isEnabled()) {
            return null;
        }

        return WalletResource::make($account->wallet)->resolve();
    }
}
