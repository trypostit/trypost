<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\Billing\BuildSubscriptionChurn;
use App\Actions\Admin\Billing\BuildSubscriptionOverview;
use App\Actions\Admin\Billing\ListSubscriptions;
use App\Actions\Analytics\ResolveAnalyticsDateRange;
use App\Actions\Analytics\ResolveAnalyticsRangePreset;
use App\Enums\Analytics\DateRangePreset;
use App\Http\Controllers\Concerns\LoadsTabProps;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Subscription\IndexSubscriptionRequest;
use App\Http\Resources\Admin\SubscriptionResource;
use App\Support\Admin\Billing\StripeNetMrr;
use App\Support\Admin\Billing\SubscriptionHistory;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Inertia\Inertia;
use Inertia\Response;

class SubscriptionController extends Controller
{
    use LoadsTabProps;

    public function index(IndexSubscriptionRequest $request, ResolveAnalyticsRangePreset $presets, ResolveAnalyticsDateRange $dateRange): Response
    {
        $timezone = $request->user()->timezone;
        ['range' => $preset, 'selection' => $selection] = $presets->selection($request->validated(), $timezone);
        $bounds = ['min' => now($timezone)->subDays(IndexSubscriptionRequest::MAX_DAYS_BACK)->toDateString(), 'max' => now($timezone)->toDateString()];
        $range = $dateRange->execute($bounds, $selection);

        return Inertia::render('admin/billing/subscriptions/Index', [
            'tab' => $request->string('tab')->toString(),
            'overview' => fn (): array => BuildSubscriptionOverview::execute($range, $this->history()),
            'netMrr' => Inertia::defer(fn (): array => StripeNetMrr::read()),
            ...$this->tabProps($request, [
                'churn' => fn (): array => BuildSubscriptionChurn::execute($range, $this->history()),
            ]),
            'subscriptions' => Inertia::scroll(fn (): AnonymousResourceCollection => SubscriptionResource::collection(
                ListSubscriptions::execute($request->status(), $request->validated('search'))->paginate((int) config('app.pagination.default')),
            ))->matchOn('data.id'),
            'statusCounts' => fn (): array => ListSubscriptions::statusCounts($request->validated('search')),
            'ranges' => DateRangePreset::admin(),
            'range' => $range->toArray(),
            'bounds' => $bounds,
            'filters' => [
                'range' => $preset,
                ...$range->toArray(),
                'status' => $request->status()->value,
                'search' => (string) $request->validated('search'),
            ],
        ]);
    }

    private function history(): SubscriptionHistory
    {
        return once(fn (): SubscriptionHistory => SubscriptionHistory::read());
    }
}
