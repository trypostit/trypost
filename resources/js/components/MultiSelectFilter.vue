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
import { useBelowBreakpoint } from '@/composables/useBreakpoint';
import { filterBySearch } from '@/lib/search';
import type { MultiSelectOption } from '@/types/multi-select';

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
        sheetBelowSm: false,
    },
);

const [DefinePanel, ReusePanel] = createReusableTemplate();
const belowSm = useBelowBreakpoint('sm');
const asSheet = computed(() => props.sheetBelowSm && belowSm.value);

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

const visibleOptions = computed(() =>
    filterBySearch(props.options, search.value, (option) => [
        option.searchText ?? option.label,
    ]),
);

const pickableOptions = computed(() =>
    visibleOptions.value.filter((option) => !option.disabled),
);

const disabledOptions = computed(() =>
    visibleOptions.value.filter((option) => option.disabled),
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

const selectedCount = computed(
    () => selectedIds.value.length + props.extraCount,
);

const close = (): void => {
    open.value = false;
};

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
                {{ selectedCount ? deselectAllLabel : selectAllLabel }}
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
            <div
                v-for="option in pickableOptions"
                :key="option.id"
                class="flex cursor-pointer items-center gap-3 rounded-lg text-sm transition-control hover:bg-accent"
                :class="optionRowClass"
                :data-testid="`${testId}-option-${option.id}`"
                @click="toggle(option.id)"
            >
                <Checkbox
                    v-if="checkboxPosition === 'start'"
                    :model-value="selectedIds.includes(option.id)"
                    :aria-label="option.ariaLabel ?? option.label"
                    :data-testid="`${testId}-checkbox-${option.id}`"
                    @click.stop
                    @update:model-value="toggle(option.id)"
                />
                <span class="min-w-0 flex-1">
                    <slot name="option" :option="option">{{
                        option.label
                    }}</slot>
                </span>
                <Checkbox
                    v-if="checkboxPosition === 'end'"
                    :model-value="selectedIds.includes(option.id)"
                    :aria-label="option.ariaLabel ?? option.label"
                    :data-testid="`${testId}-checkbox-${option.id}`"
                    @click.stop
                    @update:model-value="toggle(option.id)"
                />
            </div>
            <HoverCard
                v-for="option in disabledOptions"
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
                            v-if="checkboxPosition === 'start'"
                            disabled
                            :aria-label="option.ariaLabel ?? option.label"
                            :data-testid="`${testId}-checkbox-${option.id}`"
                        />
                        <span class="min-w-0 flex-1">
                            <slot name="option" :option="option">{{
                                option.label
                            }}</slot>
                        </span>
                        <Checkbox
                            v-if="checkboxPosition === 'end'"
                            disabled
                            :aria-label="option.ariaLabel ?? option.label"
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
                    :aria-label="iconOnlyOnMobile ? label : undefined"
                    :class="[
                        'shrink-0 data-[state=open]:bg-accent',
                        { 'max-sm:border max-sm:border-border-strong': iconOnlyOnMobile },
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
