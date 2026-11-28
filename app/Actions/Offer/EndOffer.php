<?php

declare(strict_types=1);

namespace App\Actions\Offer;

use App\Actions\Activity\RecordAdminAction;
use App\Enums\Activity\AdminActionType;
use App\Enums\Offer\OfferState;
use App\Models\Offer;
use App\Models\User;
use Carbon\CarbonInterface;

class EndOffer
{
    public function __construct(private readonly RecordAdminAction $recordAdminAction) {}

    public function execute(User $admin, Offer $offer): void
    {
        if ($offer->state() === OfferState::Ended) {
            return;
        }

        $offer->update(self::endingNow($offer));
        $this->recordAdminAction->execute($admin, AdminActionType::EndOffer, $offer, ['slug' => $offer->slug]);
    }

    /** @return array{starts_at?: CarbonInterface, ends_at: CarbonInterface} */
    private static function endingNow(Offer $offer): array
    {
        $now = now();

        if ($offer->state() === OfferState::Scheduled) {
            return ['starts_at' => $now, 'ends_at' => $now];
        }

        return ['ends_at' => $now];
    }
}
