<script setup lang="ts">
import { computed, ref, watch } from 'vue';

import {
    carouselDotSize,
    carouselWindowStart,
    type CarouselDotSize,
} from '@/lib/app/carouselDots';
import { filled } from '@/lib/helpers';
import type { MediaItem } from '@/types/app/media';

interface CarouselDot {
    id: string;
    index: number;
    active: boolean;
    size: CarouselDotSize;
}

interface DotElement {
    is: string;
    type?: string;
}

const SIZE_CLASSES: Record<CarouselDotSize, string> = {
    full: 'size-1.5',
    medium: 'size-1',
    small: 'size-0.5',
};

const props = withDefaults(
    defineProps<{
        media: MediaItem[];
        active?: number;
        activeClass?: string;
        inactiveClass?: string;
        selectable?: boolean;
    }>(),
    {
        active: 0,
        activeClass: 'bg-white',
        inactiveClass: 'bg-white/50',
        selectable: false,
    },
);

const emit = defineEmits<{ select: [index: number] }>();

const windowStart = ref(0);

watch(
    [() => props.active, () => props.media.length],
    ([active, total]) => {
        windowStart.value = carouselWindowStart(active, total, windowStart.value);
    },
    { immediate: true },
);

const dots = computed((): CarouselDot[] =>
    props.media.flatMap((item, index) => {
        const size = carouselDotSize(index, props.media.length, windowStart.value);

        if (filled(size)) {
            return [{ id: item.id, index, active: index === props.active, size }];
        }

        return [];
    }),
);

const dotElement = computed((): DotElement => {
    if (props.selectable) {
        return { is: 'button', type: 'button' };
    }

    return { is: 'span' };
});

const dotColorClass = (dot: CarouselDot): string => {
    if (dot.active) {
        return props.activeClass;
    }

    return props.inactiveClass;
};

const selectDot = (dot: CarouselDot): void => {
    if (!props.selectable) {
        return;
    }

    emit('select', dot.index);
};
</script>

<template>
    <TransitionGroup
        tag="div"
        class="relative flex items-center justify-center gap-1"
        move-class="transition-transform duration-200 ease-out"
        enter-active-class="transition-[opacity,transform] duration-200 ease-out"
        enter-from-class="scale-0 opacity-0"
        leave-active-class="absolute transition-opacity duration-150"
        leave-to-class="opacity-0"
    >
        <component
            :is="dotElement.is"
            v-for="dot in dots"
            :key="dot.id"
            :type="dotElement.type"
            class="shrink-0 rounded-full transition-[width,height,background-color] duration-200 ease-out"
            :class="[SIZE_CLASSES[dot.size], dotColorClass(dot)]"
            :data-size="dot.size"
            :data-active="dot.active"
            data-testid="carousel-dot"
            @click="selectDot(dot)"
        />
    </TransitionGroup>
</template>
