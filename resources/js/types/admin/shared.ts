import type { BadgeVariants } from '@/components/ui/badge';

export type BadgeVariant = NonNullable<BadgeVariants['variant']>;

export interface AdminChange {
    value: number;
    label: string;
    inverted?: boolean;
}

export interface AdminStat {
    key: string;
    label: string;
    value: string;
    hint?: string;
    change?: AdminChange | null;
    loading?: boolean;
}

export interface AdminMetricTab<Value extends string = string> {
    value: Value;
    label: string;
    figure: string;
    hint?: string;
    change?: AdminChange | null;
}

export interface AdminDetailRow {
    key: string;
    label: string;
    value?: string;
}

export interface AdminTableColumn {
    key: string;
    label: string;
    numeric?: boolean;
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
    platform?: string;
    hint?: string;
    href?: string;
    bar?: number;
    barClass?: string;
}
