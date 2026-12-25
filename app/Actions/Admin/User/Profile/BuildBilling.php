<?php

declare(strict_types=1);

namespace App\Actions\Admin\User\Profile;

use App\Actions\Billing\ListAccountCards;
use App\Http\Resources\Admin\InvoiceResource;
use App\Http\Resources\Admin\OfferRedemptionResource;
use App\Http\Resources\App\PaymentMethodResource;
use App\Http\Resources\App\SubscriptionDiscountResource;
use App\Models\Account;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Discount;
use Laravel\Cashier\Invoice;
use Laravel\Cashier\PaymentMethod;
use Stripe\Subscription as StripeSubscription;
use Throwable;

class BuildBilling
{
    private const int INVOICES = 12;

    private const array UNPAID_STATUSES = [
        StripeSubscription::STATUS_PAST_DUE,
        StripeSubscription::STATUS_UNPAID,
        StripeSubscription::STATUS_INCOMPLETE,
        StripeSubscription::STATUS_INCOMPLETE_EXPIRED,
    ];

    /** @return array<string, mixed> */
    public static function execute(User $user): array
    {
        $account = $user->account?->loadMissing(['plan', 'subscriptions', 'offers']);

        if (blank($account)) {
            return ['account' => null];
        }

        $subscription = $account->subscription(Account::SUBSCRIPTION_NAME);

        return [
            'account' => [
                'stripe_id' => $account->stripe_id,
                'has_app_access' => $account->hasAppAccess(),
                'generic_trial_ends_at' => $account->trial_ends_at?->toIso8601String(),
            ],
            'plan' => $account->plan?->name,
            'channels' => [
                'connected' => $account->billableChannelCount(),
                'included' => $account->includedChannels(),
                'billed' => $subscription?->quantity,
                'bills_extra' => (bool) $account->plan?->bills_extra_channels,
                'must_review' => $account->mustReviewChannels(),
            ],
            'subscription' => self::subscription($subscription),
            'offers' => OfferRedemptionResource::collection($account->offers)->resolve(),
            'stripe' => self::fromStripe($account, $subscription),
            'wallet' => BuildWallet::execute($account),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function subscription(?Subscription $subscription): ?array
    {
        if (blank($subscription)) {
            return null;
        }

        $endsAt = $subscription->ends_at?->toIso8601String();

        return [
            'state' => self::state($subscription),
            'interval' => Plan::intervalForStripePrice($subscription->stripe_price)?->value,
            'started_at' => $subscription->created_at?->toIso8601String(),
            'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
            'cancels_at' => $subscription->onGracePeriod() ? $endsAt : null,
            'ended_at' => $subscription->ended() ? $endsAt : null,
        ];
    }

    private static function state(Subscription $subscription): string
    {
        if (collect(self::UNPAID_STATUSES)->contains($subscription->stripe_status)) {
            return $subscription->stripe_status;
        }

        if ($subscription->onGracePeriod()) {
            return 'cancelling';
        }

        if ($subscription->ended()) {
            return StripeSubscription::STATUS_CANCELED;
        }

        return $subscription->stripe_status;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function fromStripe(Account $account, ?Subscription $subscription): ?array
    {
        if (blank($account->stripe_id)) {
            return null;
        }

        try {
            $invoices = $account->invoicesIncludingPending(['limit' => self::INVOICES, 'expand' => ['data.discounts']]);

            return [
                'cards' => self::cards($account, $subscription),
                'discount' => self::discount($subscription?->discount() ?? $account->discount()),
                'used_discounts' => $invoices->flatMap(fn (Invoice $invoice): array => self::usedDiscounts($invoice))->values()->all(),
                'invoices' => $invoices
                    ->map(fn (Invoice $invoice): array => InvoiceResource::make($invoice)->resolve())
                    ->values()
                    ->all(),
                'error' => null,
            ];
        } catch (Throwable $exception) {
            report($exception);

            return ['cards' => [], 'discount' => null, 'used_discounts' => [], 'invoices' => [], 'error' => $exception->getMessage()];
        }
    }

    /**
     * A once-only coupon leaves the subscription after its first invoice, so it
     * still shows only on invoices; Stripe sends an unexpanded discount as its id.
     *
     * @return list<array{name: string|null, amount_off: string, invoice_date: string}>
     */
    private static function usedDiscounts(Invoice $invoice): array
    {
        $stripeInvoice = $invoice->asStripeInvoice();
        $amounts = collect($stripeInvoice->total_discount_amounts)
            ->mapWithKeys(fn (object $amount): array => [(string) data_get($amount, 'discount') => (int) data_get($amount, 'amount')]);

        return collect($stripeInvoice->discounts)
            ->filter(fn (mixed $discount): bool => is_object($discount))
            ->map(fn (object $discount): array => [
                'name' => data_get($discount, 'coupon.name') ?? data_get($discount, 'coupon.id'),
                'amount_off' => Cashier::formatAmount((int) $amounts->get((string) data_get($discount, 'id'), 0), $stripeInvoice->currency),
                'invoice_date' => $invoice->date()->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private static function cards(Account $account, ?Subscription $subscription): array
    {
        if (filled($subscription)) {
            return ListAccountCards::execute($account, $subscription);
        }

        return $account->paymentMethods('card')
            ->map(fn (PaymentMethod $card): array => PaymentMethodResource::make($card)->resolve())
            ->values()
            ->all();
    }

    /**
     * @return array{value: string, duration: string, ends_at: string|null, name: string|null, promotion_code: string|null}|null
     */
    private static function discount(?Discount $discount): ?array
    {
        if (blank($discount)) {
            return null;
        }

        return [
            ...SubscriptionDiscountResource::make($discount)->resolve(),
            'name' => $discount->coupon()->name(),
            'promotion_code' => $discount->promotionCode()?->code,
        ];
    }
}
