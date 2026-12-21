<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\Billing\CheckoutOrigin;
use App\Enums\Billing\Interval;
use App\Models\Account;
use App\Models\Plan;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class ChangePlan
{
    public function __construct(private StartSubscriptionCheckout $checkout) {}

    /**
     * Subscribes a generic trial through Stripe Checkout, charged at once,
     * with a coupon offer the owner claimed meanwhile.
     */
    public function execute(Account $account, Plan $plan, Interval $interval): Response
    {
        $authorization = Gate::inspect('swapPlan', [$account, $plan]);

        if ($authorization->denied()) {
            return back()->with('flash.error', $authorization->message());
        }

        $priceId = $interval->priceIdFor($plan);

        abort_if(blank($priceId), Response::HTTP_UNPROCESSABLE_ENTITY, 'No price configured for this interval');

        return $this->checkout->redirect(
            $account,
            $priceId,
            route('app.billing.index'),
            $plan,
            $account->currentOffer(withTrial: false),
            CheckoutOrigin::Billing,
        );
    }
}
