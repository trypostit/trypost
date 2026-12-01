<?php

declare(strict_types=1);

namespace App\Actions\Admin\Offer;

use App\Actions\Admin\RecordAction;
use App\Enums\Admin\ActionType;
use App\Enums\Admin\Offer\OfferState;
use App\Models\Offer;
use App\Models\User;
use Carbon\CarbonInterface;

class EndOffer
{
    public function __construct(private readonly RecordAction $recordAction) {}

    public function execute(User $admin, Offer $offer): void
    {
        if ($offer->state() === OfferState::Ended) {
            return;
        }

        $offer->update(self::endingNow($offer));
        $this->recordAction->execute($admin, ActionType::EndOffer, $offer, ['slug' => $offer->slug]);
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
