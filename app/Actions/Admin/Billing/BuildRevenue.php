<?php

declare(strict_types=1);

namespace App\Actions\Admin\Billing;

use App\Dto\Analytics\DateRange;
use App\Enums\Admin\Billing\RevenueKind;
use App\Enums\Invoice\Kind;
use App\Models\Invoice;
use App\Support\Analytics\MetricComparison;
use Illuminate\Support\Collection;

class BuildRevenue
{
    private const array COLUMNS = ['id', 'kind', 'stripe_subscription_id', 'billing_reason', 'plan_id', 'interval', 'offer_id', 'currency', 'customer_country', 'amount_paid_usd', 'amount_refunded_usd', 'fee_usd', 'paid_at', 'refunded_at'];

    /**
     * @return array<string, mixed>
     */
    public static function execute(DateRange $range): array
    {
        $paid = self::paid($range);
        $kinds = self::kinds($paid);
        $refunded = self::refunded($range);
        $previous = $range->previous();
        $previousPaid = self::paid($previous);
        $paidByKind = $paid->groupBy(fn (Invoice $invoice): string => $kinds->get($invoice->id)->value);
        $totals = self::totals($paid, $kinds, $refunded);
        $before = self::totals($previousPaid, self::kinds($previousPaid), self::refunded($previous));

        return [
            'totals' => $totals,
            'changes' => collect($totals)
                ->map(fn (int $value, string $metric): ?float => MetricComparison::change($value, data_get($before, $metric)))
                ->all(),
            'days' => $range->calendarDays(),
            'kinds' => collect(RevenueKind::cases())
                ->map(fn (RevenueKind $kind): array => [
                    'key' => $kind->value,
                    'label' => $kind->label(),
                    'cents_by_day' => $range->countsPerDay(self::centsPerDay($range, $paidByKind->get($kind->value, collect()), 'paid_at', 'amount_paid_usd')),
                ])
                ->all(),
            'refunds_by_day' => $range->countsPerDay(self::centsPerDay($range, $refunded, 'refunded_at', 'amount_refunded_usd')),
            'plans' => self::breakdown($paid, fn (Invoice $invoice): string => self::planLabel($invoice)),
            'offers' => self::breakdown($paid, fn (Invoice $invoice): string => $invoice->offer?->slug ?? 'No offer'),
            'countries' => self::countries($paid),
        ];
    }

    /**
     * @return Collection<int, Invoice>
     */
    private static function paid(DateRange $range): Collection
    {
        return Invoice::query()
            ->paidBetween($range->startsAt(), $range->endsAt())
            ->with(['plan:id,name', 'offer:id,slug'])
            ->get(self::COLUMNS);
    }

    /**
     * @param  Collection<int, Invoice>  $invoices
     * @return Collection<string, RevenueKind>
     */
    private static function kinds(Collection $invoices): Collection
    {
        $firstCharges = Invoice::query()
            ->paid()
            ->whereIn('stripe_subscription_id', $invoices->pluck('stripe_subscription_id')->filter()->unique())
            ->orderBy('paid_at')
            ->orderBy('id')
            ->get(['id', 'stripe_subscription_id'])
            ->unique('stripe_subscription_id')
            ->pluck('id');

        return $invoices->mapWithKeys(fn (Invoice $invoice): array => [
            $invoice->id => RevenueKind::forInvoice($invoice, $firstCharges->contains($invoice->id)),
        ]);
    }

    /**
     * @return Collection<int, Invoice>
     */
    private static function refunded(DateRange $range): Collection
    {
        return Invoice::query()
            ->refundedBetween($range->startsAt(), $range->endsAt())
            ->get(self::COLUMNS);
    }

    /**
     * @param  Collection<int, Invoice>  $paid
     * @param  Collection<string, RevenueKind>  $kinds
     * @param  Collection<int, Invoice>  $refunded
     * @return array{gross_cents: int, refunds_cents: int, net_cents: int, fees_cents: int, payments: int, new_subscriptions: int}
     */
    private static function totals(Collection $paid, Collection $kinds, Collection $refunded): array
    {
        $gross = (int) $paid->sum('amount_paid_usd');
        $refunds = (int) $refunded->sum('amount_refunded_usd');

        return [
            'gross_cents' => $gross,
            'refunds_cents' => $refunds,
            'net_cents' => $gross - $refunds,
            'fees_cents' => (int) $paid->sum('fee_usd'),
            'payments' => $paid->count(),
            'new_subscriptions' => $kinds->filter(fn (RevenueKind $kind): bool => $kind === RevenueKind::New)->count(),
        ];
    }

    /**
     * @param  Collection<int, Invoice>  $invoices
     * @return Collection<string, int>
     */
    private static function centsPerDay(DateRange $range, Collection $invoices, string $dateColumn, string $amountColumn): Collection
    {
        return $invoices
            ->groupBy(fn (Invoice $invoice): string => $range->localDate($invoice->{$dateColumn}))
            ->map(fn (Collection $day): int => (int) $day->sum($amountColumn));
    }

    /**
     * @param  Collection<int, Invoice>  $paid
     * @param  callable(Invoice): string  $label
     * @return list<array{label: string, payments: int, cents: int}>
     */
    private static function breakdown(Collection $paid, callable $label): array
    {
        return $paid
            ->groupBy($label)
            ->map(fn (Collection $group, string $value): array => [
                'label' => $value,
                'payments' => $group->count(),
                'cents' => (int) $group->sum('amount_paid_usd'),
            ])
            ->sortByDesc('cents')
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Invoice>  $paid
     * @return list<array{code: string|null, payments: int, cents: int}>
     */
    private static function countries(Collection $paid): array
    {
        return $paid
            ->groupBy(fn (Invoice $invoice): string => (string) $invoice->customer_country)
            ->map(fn (Collection $group, string $code): array => [
                'code' => filled($code) ? $code : null,
                'payments' => $group->count(),
                'cents' => (int) $group->sum('amount_paid_usd'),
            ])
            ->sortByDesc('cents')
            ->values()
            ->all();
    }

    private static function planLabel(Invoice $invoice): string
    {
        if ($invoice->kind === Kind::Wallet) {
            return 'Balance top-up';
        }

        if (blank($invoice->plan)) {
            return 'No plan';
        }

        if (blank($invoice->interval)) {
            return $invoice->plan->name;
        }

        return "{$invoice->plan->name} · {$invoice->interval->value}";
    }
}
