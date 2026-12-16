<?php

declare(strict_types=1);

namespace App\Services\Analytics\Collectors\Publications;

use App\Dto\Analytics\PublicationPage;
use App\Models\SocialAccount;
use Carbon\CarbonImmutable;

abstract class AbstractPublicationHistoryCollector extends AbstractApiPublicationCollector
{
    abstract public function page(
        SocialAccount $account,
        ?string $cursor,
        CarbonImmutable $cutoff,
    ): PublicationPage;

    public function pageOfSize(
        SocialAccount $account,
        ?string $cursor,
        CarbonImmutable $cutoff,
        int $pageSize,
        ?CarbonImmutable $publishedBefore = null,
    ): PublicationPage {
        return $this->page($account, $cursor, $cutoff);
    }
}
