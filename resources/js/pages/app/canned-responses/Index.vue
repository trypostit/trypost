<script setup lang="ts">
import { Head, InfiniteScroll, router } from '@inertiajs/vue3';
import { IconPencil, IconPlus, IconTrash } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';

import CannedResponsesEmptyIllustration from '@/components/app/canned-responses/CannedResponsesEmptyIllustration.vue';
import CannedResponseText from '@/components/app/canned-responses/CannedResponseText.vue';
import CreateDialog from '@/components/app/canned-responses/CreateDialog.vue';
import EditDialog from '@/components/app/canned-responses/EditDialog.vue';
import EmptyState from '@/components/app/EmptyState.vue';
import ConfirmDeleteModal from '@/components/ConfirmDeleteModal.vue';
import SettingsListRow from '@/components/settings/SettingsListRow.vue';
import SettingsSearch from '@/components/settings/SettingsSearch.vue';
import { Button } from '@/components/ui/button';
import { TableLoadMore } from '@/components/ui/table';
import debounce from '@/debounce';
import SettingsLayout from '@/layouts/SettingsLayout.vue';
import { blank } from '@/lib/helpers';
import {
    destroy as cannedResponsesDestroy,
    index as cannedResponsesIndex,
} from '@/routes/app/inbox/canned-responses';
import type { CannedResponse } from '@/types/app/canned-response';

interface Props {
    cannedResponses: { data: CannedResponse[] };
    hasData: boolean;
    filters: { search: string };
}

const props = defineProps<Props>();

const searchQuery = ref(props.filters.search);

const hasNoResults = computed(() => blank(props.cannedResponses.data));

const search = debounce(() => {
    router.get(
        cannedResponsesIndex.url(),
        { search: searchQuery.value || undefined },
        {
            preserveState: true,
            preserveScroll: true,
            reset: ['cannedResponses'],
        },
    );
}, 300);

watch(searchQuery, () => search());

const isCreateDialogOpen = ref(false);
const isEditDialogOpen = ref(false);
const editingCannedResponse = ref<CannedResponse | null>(null);

const openCreateDialog = (): void => {
    isCreateDialogOpen.value = true;
};

const openEditDialog = (cannedResponse: CannedResponse): void => {
    editingCannedResponse.value = cannedResponse;
    isEditDialogOpen.value = true;
};

const deleteModal = ref<InstanceType<typeof ConfirmDeleteModal> | null>(null);
const deletingName = ref('');

const confirmDelete = (cannedResponse: CannedResponse): void => {
    deletingName.value = cannedResponse.name;
    deleteModal.value?.open({
        url: cannedResponsesDestroy.url(cannedResponse.id),
    });
};
</script>

<template>
    <Head :title="$t('canned_responses.title')" />

    <SettingsLayout
        :title="$t('canned_responses.title')"
        :description="$t('canned_responses.description')"
        :centered="!hasData"
    >
        <template #actions>
            <Button
                data-testid="create-canned-response-button"
                :aria-label="$t('canned_responses.new')"
                @click="openCreateDialog"
            >
                <IconPlus class="size-4" />
                <span class="hidden sm:inline">{{
                    $t('canned_responses.new')
                }}</span>
            </Button>
        </template>

        <EmptyState
            v-if="!hasData"
            :title="$t('canned_responses.empty_title')"
            :description="$t('canned_responses.empty_description')"
            data-testid="canned-responses-empty"
        >
            <template #illustration>
                <CannedResponsesEmptyIllustration />
            </template>
            <template #action>
                <Button
                    data-testid="canned-responses-empty-create"
                    @click="openCreateDialog"
                >
                    <IconPlus class="size-4" />
                    {{ $t('canned_responses.new') }}
                </Button>
            </template>
        </EmptyState>

        <div v-else class="flex flex-col gap-3">
            <SettingsSearch
                v-model="searchQuery"
                :placeholder="$t('canned_responses.search')"
            />

            <EmptyState
                v-if="hasNoResults"
                :title="$t('canned_responses.no_search_results')"
                :description="$t('canned_responses.try_different_search')"
                data-testid="canned-responses-no-results"
            >
                <template #illustration>
                    <CannedResponsesEmptyIllustration />
                </template>
            </EmptyState>

            <InfiniteScroll
                v-else
                data="cannedResponses"
                items-element="#canned-responses-body"
                preserve-url
            >
                <ul id="canned-responses-body" class="flex flex-col gap-2">
                    <SettingsListRow
                        v-for="cannedResponse in cannedResponses.data"
                        :key="cannedResponse.id"
                        :data-testid="`canned-response-row-${cannedResponse.id}`"
                    >
                        <p
                            class="truncate text-sm leading-tight font-emphasis text-foreground"
                        >
                            {{ cannedResponse.name }}
                        </p>
                        <p
                            class="line-clamp-2 text-sm break-words whitespace-pre-line text-muted-foreground"
                            :data-testid="`canned-response-content-${cannedResponse.id}`"
                        >
                            <CannedResponseText
                                :content="cannedResponse.content"
                                :test-id="`canned-response-content-${cannedResponse.id}`"
                            />
                        </p>
                        <template #actions>
                            <div class="flex shrink-0 items-center gap-1">
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    class="text-muted-foreground"
                                    :aria-label="
                                        $t('canned_responses.actions.edit')
                                    "
                                    :title="$t('canned_responses.actions.edit')"
                                    :data-testid="`edit-canned-response-${cannedResponse.id}`"
                                    @click="openEditDialog(cannedResponse)"
                                >
                                    <IconPencil class="size-4" />
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    class="text-destructive-text"
                                    :aria-label="
                                        $t('canned_responses.actions.delete')
                                    "
                                    :title="
                                        $t('canned_responses.actions.delete')
                                    "
                                    :data-testid="`delete-canned-response-${cannedResponse.id}`"
                                    @click="confirmDelete(cannedResponse)"
                                >
                                    <IconTrash class="size-4" />
                                </Button>
                            </div>
                        </template>
                    </SettingsListRow>
                </ul>

                <template #next="{ loading }">
                    <TableLoadMore v-if="loading" />
                </template>
            </InfiniteScroll>
        </div>
    </SettingsLayout>

    <CreateDialog v-model:open="isCreateDialogOpen" />

    <EditDialog
        v-if="editingCannedResponse"
        v-model:open="isEditDialogOpen"
        :canned-response="editingCannedResponse"
    />

    <ConfirmDeleteModal
        ref="deleteModal"
        :title="$t('canned_responses.delete.title')"
        :description="
            $t('canned_responses.delete.description', { name: deletingName })
        "
        :action="$t('canned_responses.delete.confirm')"
        :cancel="$t('common.cancel')"
    />
</template>
