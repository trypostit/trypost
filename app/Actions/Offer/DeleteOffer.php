<?php

declare(strict_types=1);

namespace App\Actions\Offer;

use App\Actions\Activity\RecordAdminAction;
use App\Enums\Activity\AdminActionType;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteOffer
{
    public const string REDEEMED_MESSAGE = 'This offer was redeemed, so it can only end.';

    public function __construct(private readonly RecordAdminAction $recordAdminAction) {}

    /**
     * The claims are locked before the redemptions are counted again, so a
     * racing redemption either lands first and stops the delete, or waits
     * and finds its claim gone.
     */
    public function execute(User $admin, Offer $offer): void
    {
        DB::transaction(function () use ($admin, $offer): void {
            $locked = Offer::query()->lockForUpdate()->findOrFail($offer->id);
            $locked->accounts()->newPivotStatement()->where('offer_id', $locked->id)->lockForUpdate()->get(['account_id']);

            if ($locked->redemptions()->exists()) {
                throw ValidationException::withMessages(['offer' => self::REDEEMED_MESSAGE]);
            }

            $this->recordAdminAction->execute($admin, AdminActionType::DeleteOffer, $locked, ['slug' => $locked->slug]);
            $locked->accounts()->detach();
            $locked->delete();
        });
    }
}
