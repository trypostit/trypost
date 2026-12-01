<script setup lang="ts">
import { IconDots } from '@tabler/icons-vue';

import { Badge, type BadgeVariant } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import date from '@/date';
import { countLabel } from '@/lib/admin/format';
import { offerConversion } from '@/lib/admin/offers';
import { filled, isNumber } from '@/lib/helpers';
import { formatFullNumber } from '@/lib/utils';
import type { AdminOffer, OfferState } from '@/types/admin/billing';

defineProps<{
    offers: AdminOffer[];
}>();

const emit = defineEmits<{
    edit: [offer: AdminOffer];
    end: [offer: AdminOffer];
    delete: [offer: AdminOffer];
}>();

const STATES: Record<OfferState, { label: string; variant: BadgeVariant }> = {
    live: { label: 'Live', variant: 'success' },
    scheduled: { label: 'Scheduled', variant: 'info' },
    full: { label: 'Full', variant: 'warning' },
    ended: { label: 'Ended', variant: 'secondary' },
};

const ENDABLE_STATES: OfferState[] = ['live', 'scheduled', 'full'];

const hasTrial = (offer: AdminOffer): boolean => {
    if (isNumber(offer.trial_days)) {
        return offer.trial_days > 0;
    }

    return false;
};

const gives = (offer: AdminOffer): string => {
    const parts: string[] = [];

    if (filled(offer.stripe_coupon_id)) {
        parts.push(`Coupon ${offer.stripe_coupon_id}`);
    }

    if (hasTrial(offer)) {
        parts.push(`${offer.trial_days}-day trial`);
    }

    if (offer.allow_promotion_codes) {
        parts.push('promotion codes');
    }

    return parts.join(' · ');
};

const rules = (offer: AdminOffer): string[] => {
    const tags: string[] = [];

    if (!offer.requires_card) {
        tags.push('No card');
    }

    if (offer.first_subscription_only) {
        tags.push('First subscription');
    }

    if (offer.show_banner) {
        tags.push('Banner');
    }

    return tags;
};

const dates = (offer: AdminOffer): string => {
    const starts = date.formatDate(offer.starts_at);

    if (filled(offer.ends_at)) {
        return `${starts} – ${date.formatDate(offer.ends_at)}`;
    }

    return `From ${starts}`;
};

const redemptions = (offer: AdminOffer): string => {
    if (filled(offer.max_redemptions)) {
        return `${formatFullNumber(offer.redeemed)} of ${formatFullNumber(offer.max_redemptions)}`;
    }

    return formatFullNumber(offer.redeemed);
};

const hasMissingCopy = (offer: AdminOffer): boolean => filled(offer.missing_copy);

const missingCopyLabel = (offer: AdminOffer): string =>
    `Copy missing in ${countLabel(offer.missing_copy.length, 'locale', 'locales')}`;

const missingCopyList = (offer: AdminOffer): string =>
    `Add it to lang/<locale>/offers.php: ${offer.missing_copy.join(', ')}`;

const canEnd = (offer: AdminOffer): boolean => ENDABLE_STATES.includes(offer.state);
const canDelete = (offer: AdminOffer): boolean => offer.redeemed === 0;

const edit = (offer: AdminOffer): void => {
    emit('edit', offer);
};

const end = (offer: AdminOffer): void => {
    emit('end', offer);
};

const remove = (offer: AdminOffer): void => {
    emit('delete', offer);
};
</script>

<template>
    <div class="overflow-hidden rounded-xl border border-border bg-card">
        <div class="overflow-x-auto">
            <Table data-testid="admin-offers">
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead class="h-11 border-r-0 px-4 sm:px-5">Offer</TableHead>
                        <TableHead class="h-11 border-r-0 px-4">Gives</TableHead>
                        <TableHead class="h-11 border-r-0 px-4">Dates</TableHead>
                        <TableHead class="h-11 border-r-0 px-4 text-right">Redeemed</TableHead>
                        <TableHead class="h-11 border-r-0 px-4 text-right">Conversion</TableHead>
                        <TableHead class="h-11 w-12 border-r-0 px-4 sm:px-5">
                            <span class="sr-only">Actions</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="offer in offers"
                        :key="offer.id"
                        class="last:border-b-0"
                        :data-testid="`admin-offer-${offer.slug}`"
                    >
                        <TableCell class="border-r-0 px-4 py-3 align-top sm:px-5">
                            <div class="flex flex-col gap-1.5">
                                <span class="flex items-center gap-2">
                                    <code class="font-mono text-sm font-emphasis text-foreground">{{
                                        offer.slug
                                    }}</code>
                                    <Badge :variant="STATES[offer.state].variant">{{ STATES[offer.state].label }}</Badge>
                                </span>
                                <Tooltip v-if="hasMissingCopy(offer)">
                                    <TooltipTrigger as-child>
                                        <button
                                            type="button"
                                            class="w-fit cursor-default rounded-sm text-start text-xs text-warning focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                            :data-testid="`admin-offer-missing-copy-${offer.slug}`"
                                        >
                                            {{ missingCopyLabel(offer) }}
                                        </button>
                                    </TooltipTrigger>
                                    <TooltipContent class="max-w-sm">
                                        {{ missingCopyList(offer) }}
                                    </TooltipContent>
                                </Tooltip>
                            </div>
                        </TableCell>
                        <TableCell class="border-r-0 px-4 py-3 align-top">
                            <div class="flex flex-col gap-1.5">
                                <span class="text-sm text-foreground">{{ gives(offer) }}</span>
                                <span class="flex flex-wrap gap-1">
                                    <Badge
                                        v-for="tag in rules(offer)"
                                        :key="tag"
                                        variant="secondary"
                                        >{{ tag }}</Badge
                                    >
                                </span>
                            </div>
                        </TableCell>
                        <TableCell class="border-r-0 px-4 py-3 align-top text-sm whitespace-nowrap text-muted-foreground">
                            {{ dates(offer) }}
                        </TableCell>
                        <TableCell class="border-r-0 px-4 py-3 text-right align-top">
                            <span class="block text-sm font-medium text-foreground tabular-nums">{{
                                redemptions(offer)
                            }}</span>
                            <span class="block text-xs text-muted-foreground tabular-nums"
                                >{{ formatFullNumber(offer.claimed) }} claimed</span
                            >
                        </TableCell>
                        <TableCell class="border-r-0 px-4 py-3 text-right align-top text-sm text-foreground tabular-nums">
                            {{ offerConversion(offer.redeemed, offer.claimed) }}
                        </TableCell>
                        <TableCell class="border-r-0 px-4 py-3 text-right align-top sm:px-5">
                            <DropdownMenu>
                                <DropdownMenuTrigger as-child>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="`Actions for ${offer.slug}`"
                                        :data-testid="`admin-offer-actions-${offer.slug}`"
                                    >
                                        <IconDots class="size-4" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem
                                        :data-testid="`admin-offer-edit-${offer.slug}`"
                                        @select="edit(offer)"
                                    >
                                        Edit
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        v-if="canEnd(offer)"
                                        :data-testid="`admin-offer-end-${offer.slug}`"
                                        @select="end(offer)"
                                    >
                                        End now
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        v-if="canDelete(offer)"
                                        variant="destructive"
                                        :data-testid="`admin-offer-delete-${offer.slug}`"
                                        @select="remove(offer)"
                                    >
                                        Delete
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>
    </div>
</template>
