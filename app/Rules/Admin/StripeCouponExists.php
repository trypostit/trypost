<?php

declare(strict_types=1);

namespace App\Rules\Admin;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Laravel\Cashier\Cashier;
use Stripe\Exception\InvalidRequestException;
use Throwable;

class StripeCouponExists implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            $coupon = Cashier::stripe()->coupons->retrieve((string) $value);
        } catch (InvalidRequestException) {
            $fail('Stripe has no coupon with this id in this account.');

            return;
        } catch (Throwable) {
            $fail("Couldn't reach Stripe to check this coupon. Try again.");

            return;
        }

        if (! $coupon->valid) {
            $fail('This coupon is no longer valid in Stripe.');

            return;
        }

        if (filled($coupon->redeem_by) || filled($coupon->max_redemptions)) {
            $fail('The offer sets its own dates and places: use a coupon without an end date or a redemption limit.');
        }
    }
}
