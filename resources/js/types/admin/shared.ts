import type { AnalyticsFilters, AnalyticsRangePreset, DateRange } from '@/types/analytics';
import type { PlatformValue } from '@/types/platform';

export interface AdminStat {
    key: string;
    label: string;
    value: string;
    hint?: string;
}

export interface AdminMetricTab<Tab extends string = string> {
    tab: Tab;
    label: string;
    value: string;
    hint?: string;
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

export interface AdminBarRow {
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

export interface AdminChartSeries {
    key: string;
    label: string;
    color: string;
    values: number[];
    format?: (index: number, value: number) => string;
}

export interface AdminRangeProps {
    ranges: Exclude<AnalyticsRangePreset, 'custom'>[];
    range: DateRange;
    bounds: { min: string | null; max: string | null };
    filters: AnalyticsFilters;
}
