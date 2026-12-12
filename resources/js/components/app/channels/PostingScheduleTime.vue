<script setup lang="ts">
import { IconX } from '@tabler/icons-vue';
import { computed } from 'vue';

import PostingScheduleTimePartSelect from '@/components/app/channels/PostingScheduleTimePartSelect.vue';
import date from '@/date';
import { HOURS, MINUTES } from '@/lib/app/postingSchedule';

type Translate = (key: string, replacements?: Record<string, string>) => string;

const props = defineProps<{
    day: number;
    dayName: string;
    time: string;
}>();

const emit = defineEmits<{
    change: [time: string];
    remove: [];
}>();

const parts = computed(() => props.time.split(':'));
const hour = computed(() => parts.value[0]);
const minute = computed(() => parts.value[1]);
const meridiem = computed(() => date.formatMeridiem(hour.value));
const testId = computed(
    () => `schedule-day-${props.day}-time-${hour.value}${minute.value}`,
);

const removeLabel = (translate: Translate): string =>
    `${props.dayName} — ${translate('channels.settings_page.remove_time', { time: props.time })}`;

const changeHour = (value: string): void => {
    emit('change', `${value}:${minute.value}`);
};

const changeMinute = (value: string): void => {
    emit('change', `${hour.value}:${value}`);
};

const remove = (): void => {
    emit('remove');
};
</script>

<template>
    <li
        class="group flex h-8 items-center justify-center @max-[63rem]:rounded-md @max-[63rem]:border @max-[63rem]:border-border @max-[63rem]:pe-1"
        :data-testid="testId"
    >
        <div class="flex items-center">
            <PostingScheduleTimePartSelect
                :value="hour"
                :label="date.formatHourPart(hour)"
                :options="HOURS"
                :format-option="date.formatHourOption"
                :edit-label="$t('channels.settings_page.edit_hour', { time })"
                :test-id="`${testId}-hour`"
                @change="changeHour"
            />
            <span class="px-0.5 text-sm font-medium text-muted-foreground">:</span>
            <PostingScheduleTimePartSelect
                :value="minute"
                :label="minute"
                :options="MINUTES"
                :edit-label="$t('channels.settings_page.edit_minute', { time })"
                :test-id="`${testId}-minute`"
                @change="changeMinute"
            />
            <span
                v-if="meridiem"
                class="ps-1 text-sm font-medium text-muted-foreground"
                :data-testid="`${testId}-meridiem`"
                >{{ meridiem }}</span
            >
        </div>

        <button
            type="button"
            class="inline-flex size-6 shrink-0 items-center justify-center rounded-md text-muted-foreground opacity-0 transition-opacity duration-300 ease-in-out group-hover:opacity-100 hover:bg-accent hover:text-foreground focus-visible:opacity-100 [@media(hover:none)]:opacity-100"
            :aria-label="removeLabel($t)"
            :data-testid="`${testId}-remove`"
            @click="remove"
        >
            <IconX class="size-4" />
        </button>
    </li>
</template>
