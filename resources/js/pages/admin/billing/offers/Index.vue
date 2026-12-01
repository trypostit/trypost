<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { IconPlus } from '@tabler/icons-vue';
import { computed, ref } from 'vue';

import CreateOfferDialog from '@/components/admin/billing/offers/CreateOfferDialog.vue';
import EditOfferDialog from '@/components/admin/billing/offers/EditOfferDialog.vue';
import OffersTable from '@/components/admin/billing/offers/OffersTable.vue';
import CountFilterTabs from '@/components/admin/shared/CountFilterTabs.vue';
import EmptyMessage from '@/components/admin/shared/EmptyMessage.vue';
import StatGrid from '@/components/admin/shared/StatGrid.vue';
import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import ConfirmDeleteModal from '@/components/ConfirmDeleteModal.vue';
import { Button } from '@/components/ui/button';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { offerConversion } from '@/lib/admin/offers';
import { filled } from '@/lib/helpers';
import { formatFullNumber } from '@/lib/utils';
import { destroy as offersDestroy } from '@/routes/admin/billing/offers';
import { store as offerEndStore } from '@/routes/admin/billing/offers/end';
import type { AdminOffer, OfferState } from '@/types/admin/billing';
import type { AdminStat, CountFilterOption } from '@/types/admin/shared';

const props = defineProps<{
    offers: AdminOffer[];
    today: string;
}>();

type OffersTab = 'all' | OfferState;

const TABS: { value: OffersTab; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'live', label: 'Live' },
    { value: 'scheduled', label: 'Scheduled' },
    { value: 'full', label: 'Full' },
    { value: 'ended', label: 'Ended' },
];

const tab = ref<OffersTab>('all');

const offersIn = (value: OffersTab): AdminOffer[] => {
    if (value === 'all') {
        return props.offers;
    }

    return props.offers.filter((offer) => offer.state === value);
};

const shownOffers = computed(() => offersIn(tab.value));

const tabCount = (value: OffersTab): string => formatFullNumber(offersIn(value).length);

const tabOptions = computed((): CountFilterOption<OffersTab>[] => TABS.map((option) => ({ ...option, count: tabCount(option.value) })));

const hasOffers = computed(() => filled(props.offers));
const hasShownOffers = computed(() => filled(shownOffers.value));

const EMPTY_MESSAGES: Record<OffersTab, string> = {
    all: 'No offers yet.',
    live: 'No offer is live.',
    scheduled: 'No offer is scheduled.',
    full: 'No offer is full.',
    ended: 'No offer has ended.',
};

const emptyMessage = computed((): string => EMPTY_MESSAGES[tab.value]);

const sum = (pick: (offer: AdminOffer) => number): number =>
    props.offers.reduce((total, offer) => total + pick(offer), 0);

const summary = computed((): AdminStat[] => [
    {
        key: 'offers-live',
        label: 'Live offers',
        value: tabCount('live'),
    },
    {
        key: 'offers-claimed',
        label: 'Claimed',
        value: formatFullNumber(sum((offer) => offer.claimed)),
        hint: 'Accounts that opened an offer link',
    },
    {
        key: 'offers-redeemed',
        label: 'Redeemed',
        value: formatFullNumber(sum((offer) => offer.redeemed)),
        hint: 'Became a subscription with the offer',
    },
    {
        key: 'offers-conversion',
        label: 'Conversion',
        value: offerConversion(sum((offer) => offer.redeemed), sum((offer) => offer.claimed)),
        hint: 'Redeemed of claimed',
    },
]);

const isCreateOpen = ref(false);
const isEditOpen = ref(false);
const editing = ref<AdminOffer | null>(null);

const openCreate = (): void => {
    isCreateOpen.value = true;
};

const openEdit = (offer: AdminOffer): void => {
    editing.value = offer;
    isEditOpen.value = true;
};

const endModal = ref<InstanceType<typeof ConfirmDeleteModal> | null>(null);
const deleteModal = ref<InstanceType<typeof ConfirmDeleteModal> | null>(null);

/** Kept after the dialog closes, so its title holds while it animates out. */
const confirmingSlug = ref('');

const askEnd = (offer: AdminOffer): void => {
    confirmingSlug.value = offer.slug;
    endModal.value?.open({ url: offerEndStore.url(offer.id) });
};

const askDelete = (offer: AdminOffer): void => {
    confirmingSlug.value = offer.slug;
    deleteModal.value?.open({ url: offersDestroy.url(offer.id) });
};

const endTitle = computed((): string => `End ${confirmingSlug.value} now?`);

const deleteTitle = computed((): string => `Delete ${confirmingSlug.value}?`);
</script>

<template>
    <Head title="Offers" />

    <AdminLayout
        title="Offers"
        description="What the Welcome checkout gives instead of the full price."
    >
        <template #actions>
            <Button data-testid="admin-offer-new" @click="openCreate">
                <IconPlus class="size-4" />
                New offer
            </Button>
        </template>

        <EmptyMessage v-if="!hasOffers" variant="page">No offers yet.</EmptyMessage>

        <div v-else class="flex flex-col gap-6">
            <AnalyticsSection title="All offers" flush>
                <StatGrid :stats="summary" />
            </AnalyticsSection>

            <CountFilterTabs v-model="tab" :options="tabOptions" test-id-prefix="admin-offers-tab" />

            <EmptyMessage v-if="!hasShownOffers" variant="page">{{ emptyMessage }}</EmptyMessage>

            <OffersTable v-else :offers="shownOffers" @edit="openEdit" @end="askEnd" @delete="askDelete" />
        </div>
    </AdminLayout>

    <CreateOfferDialog v-model:open="isCreateOpen" :today="today" />
    <EditOfferDialog v-if="filled(editing)" v-model:open="isEditOpen" :offer="editing" />

    <ConfirmDeleteModal
        ref="endModal"
        method="post"
        :title="endTitle"
        description="Nobody can claim or redeem it from now on. Who already redeemed it keeps what they got."
        action="End offer"
        action-test-id="admin-offer-confirm-submit"
    />
    <ConfirmDeleteModal
        ref="deleteModal"
        :title="deleteTitle"
        description="Nobody redeemed it. Its claims go with it, and its links stop giving anything."
        action="Delete offer"
        action-test-id="admin-offer-confirm-submit"
    />
</template>
