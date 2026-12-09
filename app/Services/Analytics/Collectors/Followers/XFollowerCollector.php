<?php

declare(strict_types=1);

namespace App\Services\Analytics\Collectors\Followers;

use App\Dto\Analytics\AccountDailyObservation;
use App\Enums\SocialAccount\GatedFeature;
use App\Enums\Wallet\WalletOperation;
use App\Exceptions\Analytics\AnalyticsCollectionException;
use App\Models\SocialAccount;
use App\Services\Analytics\Collectors\Concerns\ChargesXReads;
use Carbon\CarbonImmutable;

class XFollowerCollector extends AbstractFollowerCollector
{
    use ChargesXReads;

    public function collect(SocialAccount $account, CarbonImmutable $date): AccountDailyObservation
    {
        AnalyticsCollectionException::unlessPermitted($account, GatedFeature::Followers);

        $charge = $this->chargeRead($account, WalletOperation::XUserRead, 1, meta: ['endpoint' => 'GET /2/users/:id']);
        $response = $this->chargedRead($charge, fn () => $this->get(
            $account,
            config('trypost.platforms.x.api')."/users/{$account->platform_user_id}",
            ['user.fields' => 'public_metrics'],
        ));
        $this->settleRead($charge, filled($response->json('data')) ? 1 : 0);

        return $this->observation($date, data_get($response->json(), 'data.public_metrics.followers_count'));
    }
}
