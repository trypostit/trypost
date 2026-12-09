<?php

declare(strict_types=1);

namespace App\Actions\Admin\Quota;

use App\Enums\Admin\QuotaSource;
use App\Enums\Wallet\WalletOperation;
use App\Enums\Wallet\WalletProvider;
use App\Enums\Wallet\WalletTransactionType;
use App\Models\WalletTransaction;
use App\Services\Admin\Quota\XQuotaReader;
use App\Support\Admin\Quota\QuotaSnapshot;
use App\Support\Wallet\Micros;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class BuildXChargeComparison
{
    /**
     * X reports only the posts it read per day, so the wallets' post read
     * charges are what its number is compared with.
     *
     * @param  list<string>  $days  UTC calendar days, `Y-m-d`
     * @return list<array{date: string, charged_micros: int, charged_read_micros: int, x_debited_micros: int|null, charged: string, charged_reads: string, x_debited: string|null, difference: string|null}>
     */
    public static function execute(array $days): array
    {
        if (blank($days)) {
            return [];
        }

        $charged = self::chargedByDay(collect($days)->min(), collect($days)->max());
        $xReads = self::xReadsByDay();

        return collect($days)
            ->map(function (string $day) use ($charged, $xReads): array {
                $chargedMicros = (int) data_get($charged, "{$day}.all", 0);
                $chargedReadMicros = (int) data_get($charged, "{$day}.reads", 0);
                $xDebitedMicros = self::xDebitedOn($day, $xReads);

                return [
                    'date' => $day,
                    'charged_micros' => $chargedMicros,
                    'charged_read_micros' => $chargedReadMicros,
                    'x_debited_micros' => $xDebitedMicros,
                    'charged' => Micros::format($chargedMicros),
                    'charged_reads' => Micros::format($chargedReadMicros),
                    'x_debited' => transform($xDebitedMicros, Micros::format(...)),
                    'difference' => transform($xDebitedMicros, fn (int $micros): string => Micros::format($chargedReadMicros - $micros)),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Each charge counts on the day it was made, less what was refunded of it.
     *
     * @return Collection<string, array{all: int, reads: int}>
     */
    private static function chargedByDay(string $first, string $last): Collection
    {
        $xOperations = collect(WalletOperation::cases())->filter(fn (WalletOperation $operation): bool => $operation->provider() === WalletProvider::X)->values();

        return WalletTransaction::query()
            ->whereIn('type', [WalletTransactionType::Charge, WalletTransactionType::Adjustment])
            ->whereIn('operation', $xOperations)
            ->whereBetween('created_at', [
                CarbonImmutable::parse($first, 'UTC')->startOfDay(),
                CarbonImmutable::parse($last, 'UTC')->endOfDay(),
            ])
            ->select(['id', 'operation', 'amount_micros', 'created_at'])
            ->withSum('refunds as refunded_micros', 'amount_micros')
            ->cursor()
            ->map(fn (WalletTransaction $charge): array => [
                'date' => $charge->created_at->utc()->toDateString(),
                'operation' => $charge->operation,
                'net' => -$charge->amount_micros - (int) $charge->refunded_micros,
            ])
            ->groupBy('date')
            ->map(fn (Collection $charges): array => [
                'all' => (int) $charges->sum('net'),
                'reads' => (int) $charges->where('operation', WalletOperation::XPostRead)->sum('net'),
            ])
            ->collect();
    }

    /**
     * @return Collection<string, int>|null
     */
    private static function xReadsByDay(): ?Collection
    {
        $snapshot = QuotaSnapshot::latest(QuotaSource::X);

        if (! app(XQuotaReader::class)->isConfigured() || blank($snapshot)) {
            return null;
        }

        return collect(data_get($snapshot, 'data.usage.daily_project_usage', []))->pluck('usage', 'date');
    }

    /**
     * @param  Collection<string, int>|null  $xReads
     */
    private static function xDebitedOn(string $day, ?Collection $xReads): ?int
    {
        if (! $xReads instanceof Collection) {
            return null;
        }

        return WalletOperation::XPostRead->costOf((int) $xReads->get($day, 0));
    }
}
