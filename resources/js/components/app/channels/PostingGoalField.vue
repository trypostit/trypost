<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';

import {
    NumberField,
    NumberFieldContent,
    NumberFieldDecrement,
    NumberFieldIncrement,
    NumberFieldInput,
} from '@/components/ui/number-field';
import { MAX_GOAL } from '@/lib/app/postingSchedule';
import { filled } from '@/lib/helpers';

defineProps<{
    testIdPrefix: string;
}>();

const goal = defineModel<number>({ required: true });
const shownGoal = ref<number | undefined>(goal.value);

watch(goal, (value) => {
    shownGoal.value = value;
});

const updateGoal = async (value: number | undefined): Promise<void> => {
    shownGoal.value = value;

    if (!filled(value)) {
        await nextTick();
        shownGoal.value = goal.value;

        return;
    }

    goal.value = value;
};
</script>

<template>
    <NumberField
        :model-value="shownGoal"
        :min="1"
        :max="MAX_GOAL"
        @update:model-value="updateGoal"
    >
        <NumberFieldContent>
            <NumberFieldDecrement
                :aria-label="$t('channels.settings_page.goal_decrease')"
                :data-testid="`${testIdPrefix}-decrease`"
            />
            <NumberFieldInput
                :aria-label="$t('channels.settings_page.goal_title')"
                :data-testid="`${testIdPrefix}-value`"
            />
            <NumberFieldIncrement
                :aria-label="$t('channels.settings_page.goal_increase')"
                :data-testid="`${testIdPrefix}-increase`"
            />
        </NumberFieldContent>
    </NumberField>
</template>
