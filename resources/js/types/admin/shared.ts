import type { ChartTooltipDetail } from '@/components/ui/chart';
import type { AnalyticsFilters, AnalyticsRangePreset, DateRange } from '@/types/analytics';
import type { PlatformValue } from '@/types/platform';

export interface StatChange {
    value: number;
    label: string;
    inverted?: boolean;
}

export interface AdminStat {
    key: string;
    label: string;
    value: string;
    hint?: string;
    change?: StatChange | null;
    loading?: boolean;
}

export interface StatTab<Key extends string = string> {
    key: Key;
    label: string;
    value: string;
    hint?: string;
    change?: StatChange | null;
}

export interface AdminDetailRow {
    key: string;
    label: string;
    value?: string;
}

export interface ScrollPage<T> {
    data: T[];
    meta: { hasNextPage: boolean };
}

export interface BarListRow {
    key: string;
    label: string;
    count: number;
    share?: number;
    platform?: PlatformValue;
    hint?: string;
    href?: string;
    barPercent?: number;
    barClass?: string;
}

export type MoneyUnit = 'cents' | 'micros';

export interface AdminChartLabel {
    axis: string;
    tooltip: string;
}

export interface AdminChartSeries {
    key: string;
    label: string;
    color: string;
    values: number[];
    format?: (index: number, value: number) => string;
    details?: (index: number) => ChartTooltipDetail[];
}

export interface AdminRangeProps {
    ranges: Exclude<AnalyticsRangePreset, 'custom'>[];
    range: DateRange;
    bounds: { min: string | null; max: string | null };
    filters: AnalyticsFilters;
}

export interface CountFilterOption<Value extends string = string> {
    value: Value;
    label: string;
    count: string;
}

/** Mirrors `App\\Enums\\Account\\LifecycleStage`. */
export type LifecycleStage = 'churned' | 'signed_up' | 'onboarding' | 'connected' | 'active' | 'at_risk' | 'dormant';
