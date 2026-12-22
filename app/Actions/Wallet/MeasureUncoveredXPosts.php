<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Billing\Currency;
use App\Models\Post;
use App\Models\Wallet;
use App\Services\Wallet\ExchangeRate;
use Illuminate\Support\Collection;

class MeasureUncoveredXPosts
{
    public function __construct(private PriceUnpaidXPost $priceUnpaidXPost) {}

    /**
     * The cost of the posts, or null when the balance or an auto top-up covers it.
     *
     * @param  Collection<int, Post>  $posts
     */
    public function execute(Wallet $wallet, Collection $posts): ?int
    {
        $costMicros = (int) $posts->sum(fn (Post $post): int => $this->priceUnpaidXPost->execute($post));

        if ($costMicros <= $wallet->balance_micros) {
            return null;
        }

        if ($wallet->autoTopUpWouldCover($costMicros) && $this->canAutoTopUpPay($wallet)) {
            return null;
        }

        return $costMicros;
    }

    private function canAutoTopUpPay(Wallet $wallet): bool
    {
        if (filled($wallet->auto_top_up_pending_payment)) {
            return true;
        }

        $currency = $wallet->autoTopUpCurrency();

        if ($currency === Currency::Usd) {
            return true;
        }

        return filled(ExchangeRate::fromDollarsOrNull($currency));
    }
}
