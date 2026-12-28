<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use App\Enums\Wallet\TransactionType;
use App\Enums\Wallet\XBilledResourceType;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The resources a wallet already paid X for on one UTC day, read from the
 * `meta.x_resources` of its settled read charges. The cache holds the ids
 * known when it was written and when that was; every read also takes the
 * charges settled since then, so a stale or lost cache never charges twice.
 */
final class XBilledResources
{
    private const int CLOCK_MARGIN_SECONDS = 60;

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
        $cached = Cache::get(self::cacheKey($wallet->id, $type, $day));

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
     * @param  list<string>  $ids
     */
    public function rememberAfterCommit(array $ids): void
    {
        DB::afterCommit(fn (): bool => Cache::put(
            self::cacheKey($this->walletId, $this->type, $this->day),
            [
                'ids' => collect($this->paidIds)->merge($ids)->unique()->values()->all(),
                'checked_at' => $this->checkedAt->getTimestamp(),
            ],
            $this->day->endOfDay(),
        ));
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
        return WalletTransaction::query()
            ->where('wallet_id', $wallet->id)
            ->where('type', TransactionType::Charge)
            ->where('operation', $type->readOperation())
            ->whereBetween('created_at', [$day, $day->endOfDay()])
            ->whereNotNull('settled_at')
            ->when($settledSince, fn ($query) => $query->where('settled_at', '>=', $settledSince))
            ->pluck('meta')
            ->flatMap(fn (?array $meta): array => self::idsOfType($meta, $type))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>|null  $meta
     * @return list<string>
     */
    private static function idsOfType(?array $meta, XBilledResourceType $type): array
    {
        if (data_get($meta, 'x_resources.type') !== $type->value) {
            return [];
        }

        return data_get($meta, 'x_resources.ids', []);
    }
}
