<script setup lang="ts">
import { Link, useHttp } from '@inertiajs/vue3';
import {
    IconClipboardText,
    IconPlus,
    IconSearch,
    IconSettings,
} from '@tabler/icons-vue';
import { computed, nextTick, ref, useTemplateRef } from 'vue';

import CannedResponseForm from '@/components/app/canned-responses/CannedResponseForm.vue';
import CannedResponseText from '@/components/app/canned-responses/CannedResponseText.vue';
import FilterEmptyState from '@/components/app/FilterEmptyState.vue';
import InboxTooltip from '@/components/app/inbox/InboxTooltip.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { useCannedResponses } from '@/composables/app/inbox/useCannedResponses';
import { fillCannedResponse } from '@/lib/app/cannedResponses';
import { blank, filled } from '@/lib/helpers';
import { filterBySearch } from '@/lib/search';
import {
    index as cannedResponsesIndex,
    store as cannedResponsesStore,
} from '@/routes/app/inbox/canned-responses';
import type {
    CannedResponse,
    CannedResponsePerson,
} from '@/types/app/canned-response';
import { ListStep } from '@/types/app/inbox';

const props = withDefaults(
    defineProps<{
        person: CannedResponsePerson;
        align?: 'start' | 'center' | 'end';
        testIdPrefix?: string;
    }>(),
    { align: 'end', testIdPrefix: 'canned-responses' },
);

const emit = defineEmits<{
    insert: [text: string];
    restoreFocus: [];
}>();

const { cannedResponses, remember } = useCannedResponses();

const open = ref(false);
const view = ref<'list' | 'create'>('list');
const search = ref('');
const inserted = ref(false);
const saveError = ref(false);
const list = useTemplateRef<HTMLElement>('list');
const createForm =
    useTemplateRef<InstanceType<typeof CannedResponseForm>>('createForm');

const form = useHttp<{ name: string; content: string }, CannedResponse>({
    name: '',
    content: '',
});

const filtered = computed(() =>
    filterBySearch(cannedResponses.value, search.value, (cannedResponse) => [
        cannedResponse.name,
        cannedResponse.content,
    ]),
);

const isListView = computed(() => view.value === 'list');
const hasNoCannedResponses = computed(() => blank(cannedResponses.value));
const hasNoResults = computed(() => blank(filtered.value));

const items = (): HTMLElement[] =>
    Array.from(
        list.value?.querySelectorAll<HTMLElement>(
            '[data-canned-response-item]',
        ) ?? [],
    );

const focusFirstItem = (event: Event): void => {
    event.preventDefault();

    nextTick(() => {
        items()[0]?.focus();
    });
};

const handleOpenChange = (value: boolean): void => {
    open.value = value;

    if (value) {
        view.value = 'list';
        search.value = '';
        inserted.value = false;
    }
};

const handleCloseAutoFocus = (event: Event): void => {
    if (!inserted.value) {
        return;
    }

    event.preventDefault();
    inserted.value = false;
    emit('restoreFocus');
};

const insert = (cannedResponse: CannedResponse): void => {
    inserted.value = true;
    emit('insert', fillCannedResponse(cannedResponse.content, props.person));
    open.value = false;
};

const moveFocus = (
    event: KeyboardEvent,
    index: number,
    step: ListStep,
): void => {
    const elements = items();

    event.preventDefault();
    elements[(index + step + elements.length) % elements.length]?.focus();
};

const startCreate = (): void => {
    form.name = '';
    form.content = '';
    form.clearErrors();
    saveError.value = false;
    view.value = 'create';

    nextTick(() => {
        createForm.value?.focusName();
    });
};

const showList = (): void => {
    view.value = 'list';
};

const save = async (): Promise<void> => {
    saveError.value = false;

    try {
        const cannedResponse = await form.post(cannedResponsesStore.url());

        if (filled(cannedResponse)) {
            remember(cannedResponse);
            search.value = '';
            view.value = 'list';
        }
    } catch {
        saveError.value = !form.hasErrors;
    }
};
</script>

<template>
    <Popover :open="open" @update:open="handleOpenChange">
        <PopoverTrigger as-child>
            <slot name="trigger" :label="$t('canned_responses.picker.open')" />
        </PopoverTrigger>
        <PopoverContent
            class="w-80 max-w-[calc(100vw-2rem)] p-3"
            :align="align"
            :data-testid="`${testIdPrefix}-popover`"
            @open-auto-focus="focusFirstItem"
            @close-auto-focus="handleCloseAutoFocus"
        >
            <template v-if="isListView">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <h3 class="text-sm font-emphasis text-foreground">
                        {{ $t('canned_responses.title') }}
                    </h3>
                    <div class="flex items-center gap-1">
                        <InboxTooltip
                            :label="$t('canned_responses.picker.manage')"
                        >
                            <Button
                                as-child
                                size="icon-sm"
                                variant="ghost"
                                class="text-muted-foreground"
                            >
                                <Link
                                    :href="cannedResponsesIndex.url()"
                                    :aria-label="
                                        $t('canned_responses.picker.manage')
                                    "
                                    :data-testid="`${testIdPrefix}-settings`"
                                >
                                    <IconSettings class="size-4" />
                                </Link>
                            </Button>
                        </InboxTooltip>
                        <InboxTooltip :label="$t('canned_responses.new')">
                            <Button
                                type="button"
                                size="icon-sm"
                                variant="ghost"
                                class="text-muted-foreground"
                                :aria-label="$t('canned_responses.new')"
                                :data-testid="`${testIdPrefix}-create`"
                                @click="startCreate"
                            >
                                <IconPlus class="size-4" />
                            </Button>
                        </InboxTooltip>
                    </div>
                </div>

                <FilterEmptyState
                    v-if="hasNoCannedResponses"
                    :icon="IconClipboardText"
                    :title="$t('canned_responses.empty_title')"
                    :description="$t('canned_responses.empty_description')"
                    :test-id="`${testIdPrefix}-empty`"
                >
                    <Button
                        type="button"
                        size="sm"
                        :data-testid="`${testIdPrefix}-empty-create`"
                        @click="startCreate"
                    >
                        <IconPlus class="size-4" />
                        {{ $t('canned_responses.new') }}
                    </Button>
                </FilterEmptyState>

                <template v-else>
                    <div class="relative mb-2">
                        <IconSearch
                            class="pointer-events-none absolute start-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="search"
                            class="h-8 ps-8"
                            :placeholder="$t('canned_responses.picker.search')"
                            :aria-label="$t('canned_responses.search')"
                            :data-testid="`${testIdPrefix}-search`"
                        />
                    </div>
                    <p
                        v-if="hasNoResults"
                        class="px-1 py-3 text-sm text-muted-foreground"
                        :data-testid="`${testIdPrefix}-no-results`"
                    >
                        {{ $t('canned_responses.no_search_results') }}
                    </p>
                    <ul
                        v-else
                        ref="list"
                        class="-mx-1 flex max-h-64 flex-col gap-1.5 overflow-y-auto px-1 py-0.5"
                    >
                        <li
                            v-for="(cannedResponse, index) in filtered"
                            :key="cannedResponse.id"
                        >
                            <button
                                type="button"
                                data-canned-response-item
                                class="group flex w-full items-center gap-2 rounded-lg border border-border bg-card px-3 py-2 text-start transition-control hover:bg-muted focus-visible:bg-muted focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring"
                                :data-testid="`${testIdPrefix}-item-${cannedResponse.id}`"
                                @click="insert(cannedResponse)"
                                @keydown.down="
                                    moveFocus($event, index, ListStep.Next)
                                "
                                @keydown.up="
                                    moveFocus($event, index, ListStep.Previous)
                                "
                            >
                                <span class="flex min-w-0 flex-1 flex-col">
                                    <span
                                        class="truncate text-sm font-emphasis text-foreground"
                                        >{{ cannedResponse.name }}</span
                                    >
                                    <CannedResponseText
                                        class="truncate text-xs text-muted-foreground"
                                        :content="cannedResponse.content"
                                        :test-id="`${testIdPrefix}-content-${cannedResponse.id}`"
                                    />
                                </span>
                                <span
                                    class="shrink-0 rounded-md bg-primary px-2 py-1 text-xs font-emphasis text-primary-foreground opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100"
                                    aria-hidden="true"
                                    :data-testid="`${testIdPrefix}-insert-${cannedResponse.id}`"
                                    >{{
                                        $t('canned_responses.picker.insert')
                                    }}</span
                                >
                            </button>
                        </li>
                    </ul>
                </template>
            </template>

            <template v-else>
                <h3 class="mb-3 text-sm font-emphasis text-foreground">
                    {{ $t('canned_responses.create.title') }}
                </h3>
                <CannedResponseForm
                    ref="createForm"
                    v-model:name="form.name"
                    v-model:content="form.content"
                    mode="create"
                    :id-prefix="`${testIdPrefix}-form`"
                    compact
                    :errors="form.errors"
                    :processing="form.processing"
                    @submit="save"
                    @cancel="showList"
                />
                <p
                    v-if="saveError"
                    role="alert"
                    class="mt-2 text-sm text-destructive-text"
                >
                    {{ $t('canned_responses.save_failed') }}
                </p>
            </template>
        </PopoverContent>
    </Popover>
</template>
