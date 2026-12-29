<script setup lang="ts">
import { IconStar, IconStarFilled } from '@tabler/icons-vue';

import { range } from '@/lib/helpers';

const props = defineProps<{
    rating: number;
}>();

const STARS = range(1, 5);

const isFilled = (star: number): boolean => star <= props.rating;
</script>

<template>
    <span
        class="inline-flex shrink-0 items-center gap-0.5 text-rating"
        role="img"
        :aria-label="$t('inbox.review.rating', { rating: String(rating) })"
        :data-rating="rating"
        data-testid="inbox-review-stars"
    >
        <template v-for="star in STARS" :key="star">
            <IconStarFilled v-if="isFilled(star)" class="size-3.5" />
            <IconStar v-else class="size-3.5 text-muted-foreground" />
        </template>
    </span>
</template>
