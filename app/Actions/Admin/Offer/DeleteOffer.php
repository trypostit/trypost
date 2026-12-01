<?php

declare(strict_types=1);

namespace App\Actions\Admin\Offer;

use App\Actions\Admin\RecordAction;
use App\Enums\Admin\ActionType;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteOffer
{
    public const string CLAIMED_MESSAGE = 'Somebody claimed this offer, so it can only end.';

    public function __construct(private readonly RecordAction $recordAction) {}

    /** The claims are counted again under the offer's lock, so one made since the page loaded stops the delete. */
    public function execute(User $admin, Offer $offer): void
    {
        DB::transaction(function () use ($admin, $offer): void {
            $locked = Offer::query()->lockForUpdate()->findOrFail($offer->id);

            if (! $locked->canDelete()) {
                throw ValidationException::withMessages(['offer' => self::CLAIMED_MESSAGE]);
            }

            $this->recordAction->execute($admin, ActionType::DeleteOffer, $locked, ['slug' => $locked->slug]);
            $locked->delete();
        });
    }
}
