<script setup lang="ts">
import { IconChevronLeft, IconChevronRight } from '@tabler/icons-vue';
import { computed, watch } from 'vue';

const ARROW_CLASS =
    'pointer-events-auto absolute top-1/2 z-10 flex size-8 -translate-y-1/2 items-center justify-center rounded-full bg-black/45 text-white shadow-lg ring-1 ring-white/25 backdrop-blur-md transition-colors hover:bg-black/65 focus-visible:outline-2 focus-visible:outline-white';

const props = defineProps<{ total: number }>();

const currentIndex = defineModel<number>('index', { default: 0 });

watch(
    () => props.total,
    (total) => {
        if (currentIndex.value >= total) {
            currentIndex.value = Math.max(0, total - 1);
        }
    },
    { immediate: true },
);

const hasPrevious = computed((): boolean => currentIndex.value > 0);

const hasNext = computed((): boolean => currentIndex.value < props.total - 1);

const goToPrevious = (): void => {
    if (!hasPrevious.value) {
        return;
    }

    currentIndex.value--;
};

const goToNext = (): void => {
    if (!hasNext.value) {
        return;
    }

    currentIndex.value++;
};
</script>

<template>
    <button
        v-if="hasPrevious"
        type="button"
        data-testid="preview-media-previous"
        :class="[ARROW_CLASS, 'left-2']"
        @click="goToPrevious"
    >
        <IconChevronLeft class="size-4" stroke-width="2.5" />
    </button>
    <button
        v-if="hasNext"
        type="button"
        data-testid="preview-media-next"
        :class="[ARROW_CLASS, 'right-2']"
        @click="goToNext"
    >
        <IconChevronRight class="size-4" stroke-width="2.5" />
    </button>
</template>
