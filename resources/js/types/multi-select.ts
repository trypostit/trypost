export interface MultiSelectOption {
    id: string;
    label: string;
    searchText?: string;
    ariaLabel?: string;
    /** Leads to this page instead of being picked: no checkbox, and Select all skips it. */
    href?: string;
}
