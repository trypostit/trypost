<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\Billing\CheckoutOrigin;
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
    public function execute(Account $account, Plan $plan): Response
    {
        $authorization = Gate::inspect('swapPlan', $account);

        if ($authorization->denied()) {
            return back()->with('flash.error', $authorization->message());
        }

        $priceId = $plan->stripe_monthly_price_id;

        abort_if(blank($priceId), Response::HTTP_UNPROCESSABLE_ENTITY, 'No monthly price configured for this plan');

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
