<script setup lang="ts">
import { IconChevronDown, IconSearch } from '@tabler/icons-vue';
import { createReusableTemplate } from '@vueuse/core';
import { computed, ref, watch } from 'vue';

import BottomSheet from '@/components/BottomSheet.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    HoverCard,
    HoverCardContent,
    HoverCardTrigger,
} from '@/components/ui/hover-card';
import { Input } from '@/components/ui/input';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useBelowBreakpoint } from '@/composables/useBreakpoint';
import { blank, filled, isString } from '@/lib/helpers';
import { filterBySearch } from '@/lib/search';
import type { MultiSelectOption } from '@/types/multi-select';
import type { Translate } from '@/types/translate';

const props = withDefaults(
    defineProps<{
        options: MultiSelectOption[];
        label: string;
        searchPlaceholder: string;
        emptyMessage: string;
        selectAllLabel: string;
        deselectAllLabel: string;
        testId: string;
        contentClass?: string;
        checkboxPosition?: 'start' | 'end';
        showHeader?: boolean;
        extraCount?: number;
        align?: 'start' | 'center' | 'end';
        compact?: boolean;
        iconOnlyOnMobile?: boolean;
        bareOnMobile?: boolean;
        sheetBelowSm?: boolean;
    }>(),
    {
        contentClass: 'w-72',
        checkboxPosition: 'end',
        showHeader: true,
        extraCount: 0,
        align: 'end',
        compact: false,
        iconOnlyOnMobile: false,
        bareOnMobile: false,
        sheetBelowSm: false,
    },
);

const [DefinePanel, ReusePanel] = createReusableTemplate();
const [DefineOption, ReuseOption] = createReusableTemplate<{
    option: MultiSelectOption;
}>();
const belowSm = useBelowBreakpoint('sm');
const asSheet = computed((): boolean => {
    if (!props.sheetBelowSm) {
        return false;
    }

    return belowSm.value;
});

const emit = defineEmits<{ clear: []; close: [] }>();

const selectedIds = defineModel<string[]>({ required: true });
const open = ref(false);
const search = ref('');

watch(open, (isOpen) => {
    if (!isOpen) {
        search.value = '';
        emit('close');
    }
});

const searchTextOf = (option: MultiSelectOption): string => {
    if (isString(option.searchText)) {
        return option.searchText;
    }

    return option.label;
};

const visibleOptions = computed(() =>
    filterBySearch(props.options, search.value, (option) => [
        searchTextOf(option),
    ]),
);

const hasDisabledReason = (option: MultiSelectOption): boolean => {
    if (!option.disabled) {
        return false;
    }

    return filled(option.disabledReason);
};

/** A disabled option says why on hover and focus; a sheet has no hover, so it shows the reason under the label. */
const showsReasonTooltip = (option: MultiSelectOption): boolean => {
    if (asSheet.value) {
        return false;
    }

    return hasDisabledReason(option);
};

const reasonText = (
    t: Translate,
    option: MultiSelectOption,
): string => {
    if (!filled(option.disabledReason)) {
        return '';
    }

    return t(option.disabledReason.key, option.disabledReason.params);
};

const checkboxAtStart = computed(() => props.checkboxPosition === 'start');

const checkboxAtEnd = computed(() => props.checkboxPosition === 'end');

const reasonId = (option: MultiSelectOption): string =>
    `${props.testId}-reason-text-${option.id}`;

const reasonDescribedBy = (option: MultiSelectOption): string | undefined => {
    if (blank(option.disabledReason)) {
        return undefined;
    }

    return reasonId(option);
};

const isSelected = (option: MultiSelectOption): boolean =>
    selectedIds.value.includes(option.id);

/** A disabled option can no longer be picked, but one already picked can still be dropped. */
const isLocked = (option: MultiSelectOption): boolean => {
    if (!option.disabled) {
        return false;
    }

    return !isSelected(option);
};

const optionStateClass = (option: MultiSelectOption): string => {
    if (isLocked(option)) {
        return 'cursor-not-allowed opacity-60';
    }

    if (option.disabled) {
        return 'cursor-pointer opacity-60';
    }

    return 'cursor-pointer hover:bg-accent';
};

const optionAriaDisabled = (option: MultiSelectOption): 'true' | undefined => {
    if (isLocked(option)) {
        return 'true';
    }

    return undefined;
};

const optionDataDisabled = (option: MultiSelectOption): '' | undefined => {
    if (option.disabled) {
        return '';
    }

    return undefined;
};

const optionAriaLabel = (option: MultiSelectOption): string => {
    if (filled(option.ariaLabel)) {
        return option.ariaLabel;
    }

    return option.label;
};

const reasonClass = computed((): string => {
    if (asSheet.value) {
        return 'mt-0.5 block text-xs leading-[18px] text-muted-foreground';
    }

    return 'sr-only';
});

const bordersTriggerOnMobile = computed((): boolean => {
    if (!props.iconOnlyOnMobile) {
        return false;
    }

    return !props.bareOnMobile;
});

const isHintedOption = (option: MultiSelectOption): boolean => {
    if (!option.disabled) {
        return false;
    }

    return !hasDisabledReason(option);
};

const hintedOptions = computed(() => visibleOptions.value.filter(isHintedOption));

const listedOptions = computed(() =>
    visibleOptions.value.filter((option) => !isHintedOption(option)),
);

const optionRowClass = computed((): string => {
    if (props.compact) {
        return 'min-h-8 px-2 py-1.5 leading-5';
    }

    return 'min-h-12 p-2';
});

const toggle = (id: string): void => {
    if (selectedIds.value.includes(id)) {
        selectedIds.value = selectedIds.value.filter(
            (selected) => selected !== id,
        );

        return;
    }

    selectedIds.value = [...selectedIds.value, id];
};

const toggleOption = (option: MultiSelectOption): void => {
    if (isLocked(option)) {
        return;
    }

    toggle(option.id);
};

const selectedCount = computed(
    () => selectedIds.value.length + props.extraCount,
);

const close = (): void => {
    open.value = false;
};

const toggleAllLabel = computed((): string => {
    if (selectedCount.value) {
        return props.deselectAllLabel;
    }

    return props.selectAllLabel;
});

const triggerAriaLabel = computed((): string | undefined => {
    if (props.iconOnlyOnMobile) {
        return props.label;
    }

    return undefined;
});

const toggleAll = (): void => {
    if (selectedCount.value) {
        selectedIds.value = [];
        emit('clear');

        return;
    }

    selectedIds.value = props.options
        .filter((option) => !option.disabled)
        .map((option) => option.id);
};
</script>

<template>
    <DefineOption v-slot="{ option }">
        <div
            class="flex items-center gap-3 rounded-lg text-sm transition-control"
            :class="[optionRowClass, optionStateClass(option)]"
            :aria-disabled="optionAriaDisabled(option)"
            :data-disabled="optionDataDisabled(option)"
            :data-testid="`${testId}-option-${option.id}`"
            @click="toggleOption(option)"
        >
            <Checkbox
                v-if="checkboxAtStart"
                :model-value="isSelected(option)"
                :aria-label="optionAriaLabel(option)"
                :disabled="isLocked(option)"
                :aria-describedby="reasonDescribedBy(option)"
                :data-testid="`${testId}-checkbox-${option.id}`"
                @click.stop
                @update:model-value="toggle(option.id)"
            />
            <span class="min-w-0 flex-1">
                <slot name="option" :option="option">{{
                    option.label
                }}</slot>
                <span
                    v-if="hasDisabledReason(option)"
                    :id="reasonId(option)"
                    :class="reasonClass"
                    :data-testid="`${testId}-unavailable-${option.id}`"
                    >{{ reasonText($t, option) }}</span
                >
            </span>
            <Checkbox
                v-if="checkboxAtEnd"
                :model-value="isSelected(option)"
                :aria-label="optionAriaLabel(option)"
                :disabled="isLocked(option)"
                :aria-describedby="reasonDescribedBy(option)"
                :data-testid="`${testId}-checkbox-${option.id}`"
                @click.stop
                @update:model-value="toggle(option.id)"
            />
        </div>
    </DefineOption>
    <DefinePanel>
        <slot v-if="$slots.panel" name="panel" />
        <template v-else>
        <slot name="header" :sheet="asSheet" :close="close" />
        <div class="relative mb-2">
            <IconSearch
                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <Input
                v-model="search"
                type="search"
                :placeholder="searchPlaceholder"
                :aria-label="searchPlaceholder"
                class="pl-9"
                :data-testid="`${testId}-search`"
            />
        </div>

        <div
            v-if="showHeader"
            class="flex items-center justify-between p-2 text-sm text-foreground"
        >
            <span>{{ label }}</span>
            <button
                type="button"
                class="rounded-sm transition-control hover:text-primary-text"
                :data-testid="`${testId}-toggle-all`"
                @click="toggleAll"
            >
                {{ toggleAllLabel }}
            </button>
        </div>

        <slot name="before-options" :search="search" />

        <div
            class="max-h-72 overflow-y-auto"
            role="group"
            :aria-label="label"
        >
            <template v-if="!visibleOptions.length">
                <slot name="empty">
                    <p
                        class="px-2 py-6 text-center text-sm text-muted-foreground"
                    >
                        {{ emptyMessage }}
                    </p>
                </slot>
            </template>
            <TooltipProvider :delay-duration="0">
                <template v-for="option in listedOptions" :key="option.id">
                    <Tooltip v-if="showsReasonTooltip(option)">
                        <TooltipTrigger
                            as="div"
                            tabindex="0"
                            class="rounded-lg focus-visible:outline-2 focus-visible:outline-ring"
                            :data-testid="`${testId}-reason-trigger-${option.id}`"
                        >
                            <ReuseOption :option="option" />
                        </TooltipTrigger>
                        <TooltipContent
                            side="top"
                            :data-testid="`${testId}-reason-${option.id}`"
                        >
                            {{ reasonText($t, option) }}
                        </TooltipContent>
                    </Tooltip>
                    <ReuseOption v-else :option="option" />
                </template>
            </TooltipProvider>
            <HoverCard
                v-for="option in hintedOptions"
                :key="option.id"
                :open-delay="100"
                :close-delay="150"
            >
                <HoverCardTrigger as-child>
                    <div
                        class="flex cursor-default items-center gap-3 rounded-lg text-sm outline-hidden focus-visible:ring-2 focus-visible:ring-ring"
                        :class="optionRowClass"
                        tabindex="0"
                        aria-disabled="true"
                        :data-testid="`${testId}-option-${option.id}`"
                    >
                        <Checkbox
                            v-if="checkboxAtStart"
                            disabled
                            :aria-label="optionAriaLabel(option)"
                            :data-testid="`${testId}-checkbox-${option.id}`"
                        />
                        <span class="min-w-0 flex-1">
                            <slot name="option" :option="option">{{
                                option.label
                            }}</slot>
                        </span>
                        <Checkbox
                            v-if="checkboxAtEnd"
                            disabled
                            :aria-label="optionAriaLabel(option)"
                            :data-testid="`${testId}-checkbox-${option.id}`"
                        />
                    </div>
                </HoverCardTrigger>
                <HoverCardContent
                    v-if="$slots['disabled-hint']"
                    align="end"
                    class="w-64 rounded-xl border-0 text-sm dark:border dark:border-border"
                >
                    <slot name="disabled-hint" :option="option" />
                </HoverCardContent>
            </HoverCard>
        </div>

        <slot name="footer" />
        </template>
    </DefinePanel>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <slot name="trigger" :open="open">
                <Button
                    type="button"
                    variant="ghost"
                    role="combobox"
                    :aria-expanded="open"
                    :aria-label="triggerAriaLabel"
                    :class="[
                        'shrink-0 data-[state=open]:bg-accent',
                        { 'max-sm:border max-sm:border-border-strong': bordersTriggerOnMobile },
                        { 'max-sm:px-2': bareOnMobile },
                    ]"
                    :data-testid="`${testId}-filter`"
                >
                    <span
                        class="inline-flex size-4 shrink-0 items-center text-muted-foreground"
                    >
                        <slot name="icon" />
                    </span>
                    <span :class="{ 'max-sm:hidden': iconOnlyOnMobile }">{{
                        label
                    }}</span>
                    <span
                        v-if="selectedCount"
                        class="inline-flex h-4.5 min-w-4.5 items-center justify-center rounded-full bg-primary px-1 text-xs font-medium text-primary-foreground"
                        :data-testid="`${testId}-count`"
                        >{{ selectedCount }}</span
                    >
                    <IconChevronDown
                        class="size-4 shrink-0 text-muted-foreground"
                        :class="{ 'max-sm:hidden': bareOnMobile }"
                    />
                </Button>
            </slot>
        </PopoverTrigger>

        <PopoverContent
            v-if="!asSheet"
            :class="['max-w-[calc(100vw-2rem)] p-3', contentClass]"
            :align="align"
        >
            <ReusePanel />
        </PopoverContent>
    </Popover>
    <BottomSheet
        v-if="asSheet"
        v-model:open="open"
        :title="label"
        :show-header="false"
        :test-id="`${testId}-sheet`"
        content-class="p-3"
    >
        <ReusePanel />
    </BottomSheet>
</template>
