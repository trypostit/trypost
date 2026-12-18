<?php

declare(strict_types=1);

namespace App\Actions\Admin\Offer;

use App\Actions\Admin\RecordAction;
use App\Enums\Admin\ActionType;
use App\Models\Offer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class SaveOffer
{
    public function __construct(private readonly RecordAction $recordAction) {}

    /** @param  array{slug?: string, stripe_coupon_id: ?string, trial_days: ?int, starts_at: string, ends_at: ?string, max_redemptions: ?int, allow_promotion_codes: bool, first_subscription_only: bool, show_banner: bool, requires_card: bool, is_default: bool}  $data */
    public function execute(User $admin, array $data, ?Offer $offer = null): Offer
    {
        return DB::transaction(function () use ($admin, $data, $offer): Offer {
            if (data_get($data, 'is_default')) {
                $this->takeDefaultFromOthers($admin, $offer);
            }

            return $this->save($admin, $data, $offer);
        });
    }

    /** @param  array{slug?: string, stripe_coupon_id: ?string, trial_days: ?int, starts_at: string, ends_at: ?string, max_redemptions: ?int, allow_promotion_codes: bool, first_subscription_only: bool, show_banner: bool, requires_card: bool, is_default: bool}  $data */
    private function save(User $admin, array $data, ?Offer $offer): Offer
    {
        $timezone = $admin->timezone;
        $attributes = [
            ...collect($data)->except(['slug', 'starts_at', 'ends_at'])->all(),
            'starts_at' => CarbonImmutable::parse(data_get($data, 'starts_at'), $timezone)->startOfDay()->utc(),
            'ends_at' => transform(data_get($data, 'ends_at'), fn (string $day): CarbonImmutable => CarbonImmutable::parse($day, $timezone)->endOfDay()->utc()),
        ];

        if (blank($offer)) {
            $offer = Offer::query()->create([...$attributes, 'slug' => (string) data_get($data, 'slug')]);
            $this->recordAction->execute($admin, ActionType::CreateOffer, $offer, ['slug' => $offer->slug]);

            return $offer;
        }

        $offer->update([
            ...$attributes,
            'starts_at' => self::keepIfSameDay($offer->starts_at, data_get($attributes, 'starts_at'), $timezone),
            'ends_at' => self::keepIfSameDay($offer->ends_at, data_get($attributes, 'ends_at'), $timezone),
        ]);
        $this->recordAction->execute($admin, ActionType::UpdateOffer, $offer, ['slug' => $offer->slug, 'changes' => $offer->getChanges()]);

        return $offer;
    }

    private function takeDefaultFromOthers(User $admin, ?Offer $offer): void
    {
        // Every offer, not only the current default: two admins marking two
        // defaults then wait for each other instead of breaking the unique index.
        Offer::query()->lockForUpdate()->get(['id']);

        Offer::query()
            ->default()
            ->when(filled($offer), fn (Builder $query): Builder => $query->whereKeyNot($offer->id))
            ->get()
            ->each(function (Offer $previous) use ($admin): void {
                $previous->update(['is_default' => false]);
                $this->recordAction->execute($admin, ActionType::UpdateOffer, $previous, ['slug' => $previous->slug, 'changes' => $previous->getChanges()]);
            });
    }

    private static function keepIfSameDay(?CarbonInterface $stored, ?CarbonImmutable $submitted, string $timezone): ?CarbonInterface
    {
        if (blank($stored) || blank($submitted)) {
            return $submitted;
        }

        if ($stored->copy()->setTimezone($timezone)->isSameDay($submitted->setTimezone($timezone))) {
            return $stored;
        }

        return $submitted;
    }
}
