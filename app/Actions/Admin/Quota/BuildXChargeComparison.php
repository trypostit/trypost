<?php

declare(strict_types=1);

namespace App\Actions\Admin\Quota;

use App\Enums\Admin\QuotaSource;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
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
     * @return list<array{date: string, charged_micros: int, charged_reads_micros: int, x_debited_micros: int|null, difference_micros: int|null, charged: string, charged_reads: string, x_debited: string|null, difference: string|null}>
     */
    public static function execute(array $days): array
    {
        if (blank($days)) {
            return [];
        }

        $days = collect($days);
        $charged = self::chargedByDay($days->min(), $days->max());
        $xReadsByDay = self::xReadsByDay();

        return $days
            ->map(function (string $day) use ($charged, $xReadsByDay): array {
                $chargedMicros = (int) data_get($charged, "{$day}.all", 0);
                $chargedReadsMicros = (int) data_get($charged, "{$day}.reads", 0);
                $xDebitedMicros = self::xDebitedOn($day, $xReadsByDay);
                $differenceMicros = transform($xDebitedMicros, fn (int $micros): int => $chargedReadsMicros - $micros);

                return [
                    'date' => $day,
                    'charged_micros' => $chargedMicros,
                    'charged_reads_micros' => $chargedReadsMicros,
                    'x_debited_micros' => $xDebitedMicros,
                    'difference_micros' => $differenceMicros,
                    'charged' => Micros::format($chargedMicros),
                    'charged_reads' => Micros::format($chargedReadsMicros),
                    'x_debited' => transform($xDebitedMicros, Micros::format(...)),
                    'difference' => transform($differenceMicros, Micros::format(...)),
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
        return WalletTransaction::query()
            ->whereIn('type', [TransactionType::Charge, TransactionType::Adjustment])
            ->whereNotNull('operation')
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
                'net_micros' => -$charge->amount_micros - (int) $charge->refunded_micros,
            ])
            ->groupBy('date')
            ->map(fn (Collection $charges): array => [
                'all' => (int) $charges->sum('net_micros'),
                'reads' => (int) $charges->where('operation', Operation::XPostRead)->sum('net_micros'),
            ])
            ->collect();
    }

    /**
     * @return Collection<string, int>
     */
    private static function xReadsByDay(): Collection
    {
        if (! app(XQuotaReader::class)->isConfigured()) {
            return collect();
        }

        return collect(data_get(QuotaSnapshot::latest(QuotaSource::X), 'data.usage.daily_project_usage', []))->pluck('usage', 'date');
    }

    /**
     * @param  Collection<string, int>  $xReadsByDay
     */
    private static function xDebitedOn(string $day, Collection $xReadsByDay): ?int
    {
        if (! $xReadsByDay->has($day)) {
            return null;
        }

        return Operation::XPostRead->costMicros((int) $xReadsByDay->get($day));
    }
}
