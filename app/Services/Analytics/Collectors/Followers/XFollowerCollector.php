<?php

declare(strict_types=1);

namespace App\Services\Analytics\Collectors\Followers;

use App\Dto\Analytics\AccountDailyObservation;
use App\Enums\SocialAccount\GatedFeature;
use App\Enums\Wallet\Operation;
use App\Exceptions\Analytics\AnalyticsCollectionException;
use App\Models\SocialAccount;
use App\Services\Analytics\Collectors\Concerns\ChargesXReads;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;

class XFollowerCollector extends AbstractFollowerCollector
{
    use ChargesXReads;

    public function collect(SocialAccount $account, CarbonImmutable $date): AccountDailyObservation
    {
        AnalyticsCollectionException::unlessPermitted($account, GatedFeature::Followers);

        $response = $this->chargedRead($account, Operation::XUserRead, 1, null, ['endpoint' => 'GET /2/users/:id'], fn (): Response => $this->get(
            $account,
            config('trypost.platforms.x.api')."/users/{$account->platform_user_id}",
            ['user.fields' => 'public_metrics'],
        ), $this->returnedOneResource(...));

        return $this->observation($date, data_get($response->json(), 'data.public_metrics.followers_count'));
    }
}
