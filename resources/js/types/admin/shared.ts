export interface AdminStat {
    key: string;
    label: string;
    value: string;
    hint?: string;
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
