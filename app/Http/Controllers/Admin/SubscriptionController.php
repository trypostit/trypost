<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\Billing\BuildSubscriptionChurn;
use App\Actions\Admin\Billing\BuildSubscriptionOverview;
use App\Actions\Admin\Billing\ListSubscriptions;
use App\Actions\Analytics\ResolveAnalyticsDateRange;
use App\Actions\Analytics\ResolveAnalyticsRangePreset;
use App\Enums\Analytics\DateRangePreset;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Subscription\IndexSubscriptionRequest;
use App\Http\Resources\Admin\SubscriptionResource;
use App\Support\Admin\Billing\StripeNetMrr;
use App\Support\Admin\Billing\SubscriptionHistory;
use Closure;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\OptionalProp;
use Inertia\Response;

class SubscriptionController extends Controller
{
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
            'churn' => $this->churn($request->string('tab')->toString(), fn (): array => BuildSubscriptionChurn::execute($range, $this->history())),
            'subscriptions' => Inertia::scroll(fn (): AnonymousResourceCollection => SubscriptionResource::collection(
                ListSubscriptions::execute($request->status(), $request->search())->paginate((int) config('app.pagination.default')),
            )),
            'statusCounts' => fn (): array => ListSubscriptions::statusCounts($request->search()),
            'ranges' => DateRangePreset::admin(),
            'range' => $range->toArray(),
            'bounds' => $bounds,
            'filters' => [
                'range' => $preset,
                ...$range->toArray(),
                'status' => $request->status()->value,
                'search' => (string) $request->search(),
            ],
        ]);
    }

    /**
     * Churn reads every subscription's history: right after the page when its tab is open, else only when opened.
     *
     * @param  Closure(): array<string, mixed>  $build
     */
    private function churn(string $open, Closure $build): DeferProp|OptionalProp
    {
        if ($open === 'churn') {
            return Inertia::defer($build);
        }

        return Inertia::optional($build);
    }

    private function history(): SubscriptionHistory
    {
        return once(fn (): SubscriptionHistory => SubscriptionHistory::read());
    }
}
