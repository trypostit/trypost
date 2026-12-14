<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Stringable;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\OptionalProp;
use Inertia\ScrollProp;

trait LoadsTabProps
{
    /**
     * Each tab's data is a prop named after the tab: the open one (`?tab=`, else `$defaultTab`) loads right after the page, the others only when opened.
     *
     * @param  array<string, Closure(): mixed>  $tabs
     * @return array<string, DeferProp|OptionalProp>
     */
    protected function tabProps(Request $request, array $tabs, ?string $defaultTab = null): array
    {
        $open = $request->string('tab')->whenEmpty(fn (): Stringable => str($defaultTab))->toString();

        return collect($tabs)->map(function (Closure $build, string $tab) use ($open): DeferProp|OptionalProp {
            if ($tab === $open) {
                return Inertia::defer($build);
            }

            return Inertia::optional($build);
        })->all();
    }

    /**
     * A paged tab is sent only while it is the requested tab (`?tab=`): a scroll prop cannot be optional.
     *
     * @param  array<string, Closure(): mixed>  $tabs
     * @return array<string, ScrollProp>
     */
    protected function tabScrollProps(Request $request, array $tabs): array
    {
        return collect($tabs)
            ->only($request->string('tab')->toString())
            ->map(fn (Closure $build): ScrollProp => Inertia::scroll($build)->matchOn('data.id'))
            ->all();
    }
}
