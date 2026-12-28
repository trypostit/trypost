<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use App\Enums\Wallet\XBilledResourceType;
use App\Models\Wallet;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The resources a wallet already paid X for on one UTC day, read from the
 * `meta.x_resources` of its settled read charges. The cache holds the ids
 * known when it was written and when that was; every read also takes the
 * charges settled since then, so a stale, lost or failing cache never charges
 * twice. A charge is held just before its read is sent, so one created up to
 * a minute before the day may hold that day's ids: `day` says which.
 */
final class XBilledResources
{
    private const int CLOCK_MARGIN_SECONDS = 60;

    private const int HOLD_BEFORE_READ_SECONDS = 60;

    /**
     * @param  list<string>  $paidIds
     */
    private function __construct(
        private string $walletId,
        private XBilledResourceType $type,
        private CarbonImmutable $day,
        private array $paidIds,
        private CarbonImmutable $checkedAt,
    ) {}

    public static function paidOn(Wallet $wallet, XBilledResourceType $type, CarbonInterface $readAt): self
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('X resources are read inside a transaction holding the wallet lock.');
        }

        $day = CarbonImmutable::instance($readAt)->utc()->startOfDay();
        $checkedAt = now('UTC');
        $cached = rescue(fn (): mixed => Cache::get(self::cacheKey($wallet->id, $type, $day)), report: false);

        $paidIds = collect(data_get($cached, 'ids', []))
            ->merge(self::paidInCharges($wallet, $type, $day, self::settledSince($cached)))
            ->unique()
            ->values()
            ->all();

        return new self($wallet->id, $type, $day, $paidIds, $checkedAt);
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    public function unpaid(array $ids): array
    {
        return collect($ids)->unique()->diff($this->paidIds)->values()->all();
    }

    /**
     * What a charge settled on these ids records in its `meta.x_resources`.
     *
     * @param  list<string>  $ids
     * @return array{type: string, ids: list<string>, day: string}
     */
    public function record(array $ids): array
    {
        return ['type' => $this->type->value, 'ids' => $ids, 'day' => $this->day->toDateString()];
    }

    /**
     * @param  list<string>  $ids
     */
    public function rememberAfterCommit(array $ids): void
    {
        DB::afterCommit(fn (): bool => rescue(fn (): bool => Cache::put(
            self::cacheKey($this->walletId, $this->type, $this->day),
            [
                'ids' => collect($this->paidIds)->merge($ids)->unique()->values()->all(),
                'checked_at' => $this->checkedAt->getTimestamp(),
            ],
            $this->day->endOfDay(),
        ), false, report: false));
    }

    private static function cacheKey(string $walletId, XBilledResourceType $type, CarbonImmutable $day): string
    {
        return "wallet:{$walletId}:x-paid:{$type->value}:{$day->toDateString()}";
    }

    /**
     * @param  array{ids?: list<string>, checked_at?: int}|null  $cached
     */
    private static function settledSince(?array $cached): ?CarbonImmutable
    {
        if (blank($cached)) {
            return null;
        }

        return CarbonImmutable::createFromTimestampUTC((int) data_get($cached, 'checked_at'))->subSeconds(self::CLOCK_MARGIN_SECONDS);
    }

    /**
     * @return list<string>
     */
    private static function paidInCharges(Wallet $wallet, XBilledResourceType $type, CarbonImmutable $day, ?CarbonImmutable $settledSince): array
    {
        return $wallet->transactions()
            ->charges()
            ->settled()
            ->where('operation', $type->readOperation())
            ->whereBetween('created_at', [$day->subSeconds(self::HOLD_BEFORE_READ_SECONDS), $day->endOfDay()])
            ->when($settledSince, fn ($query) => $query->where('settled_at', '>=', $settledSince))
            ->pluck('meta')
            ->flatMap(fn (?array $meta): array => self::idsOf($meta, $type, $day))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>|null  $meta
     * @return list<string>
     */
    private static function idsOf(?array $meta, XBilledResourceType $type, CarbonImmutable $day): array
    {
        if (data_get($meta, 'x_resources.type') !== $type->value) {
            return [];
        }

        if (data_get($meta, 'x_resources.day') !== $day->toDateString()) {
            return [];
        }

        return data_get($meta, 'x_resources.ids', []);
    }
}
