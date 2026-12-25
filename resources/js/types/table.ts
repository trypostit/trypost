export interface TableColumn<Key extends string = string> {
    key: Key;
    /** The header's text; a page that translates it fills the `header` slot instead. */
    label?: string;
    numeric?: boolean;
    /** A date column: it starts with its newest day. */
    newestFirst?: boolean;
}

/** What a column sorts on: a number, a text, or nothing (always last). */
export type SortValue = number | string | null;
