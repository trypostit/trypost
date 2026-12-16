export interface MultiSelectOption {
    id: string;
    label: string;
    searchText?: string;
    ariaLabel?: string;
    disabled?: boolean;
    /** Shown as a tooltip on the option, in place of the `disabled-hint` slot. */
    disabledReason?: string;
}
