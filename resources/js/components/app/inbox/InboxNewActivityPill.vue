<script setup lang="ts">
import { IconArrowUp } from '@tabler/icons-vue';
import { computed } from 'vue';

import { Button } from '@/components/ui/button';

const props = withDefaults(
    defineProps<{
        label: string;
        testId: string;
        loading?: boolean;
    }>(),
    { loading: false },
);

const emit = defineEmits<{
    show: [];
}>();

const ariaBusy = computed((): 'true' | undefined => {
    if (props.loading) {
        return 'true';
    }

    return undefined;
});

const showNew = (): void => {
    emit('show');
};
</script>

<template>
    <div
        class="pointer-events-none sticky top-0 z-10 flex shrink-0 justify-center"
        data-testid="inbox-new-activity"
    >
        <Button
            size="sm"
            class="pointer-events-auto rounded-full px-3 shadow-sm"
            :loading="loading"
            :aria-busy="ariaBusy"
            :data-testid="testId"
            @click="showNew"
        >
            <IconArrowUp aria-hidden="true" />
            {{ label }}
        </Button>
    </div>
</template>
