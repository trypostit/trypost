<script setup lang="ts">
import { computed } from 'vue';

import PostingScheduleTime from '@/components/app/channels/PostingScheduleTime.vue';
import { Switch } from '@/components/ui/switch';
import dayjs from '@/dayjs';
import { activeLocale } from '@/language';
import {
    withDayEnabled,
    withoutTime,
    withTime,
} from '@/lib/app/postingSchedule';
import { blank, filled } from '@/lib/helpers';
import { orderedWeekdays } from '@/preferences';
import type { PostingSchedule } from '@/types/app/posting-schedule';

const props = defineProps<{
    schedule: PostingSchedule;
}>();

const emit = defineEmits<{
    change: [schedule: PostingSchedule];
}>();

const dayName = (day: number): string =>
    dayjs().locale(activeLocale.value.toLowerCase()).day(day).format('dddd');

const orderedSchedule = computed(() =>
    orderedWeekdays().flatMap((day) =>
        props.schedule.filter((entry) => entry.day === day),
    ),
);

const dayStatusKey = (enabled: boolean): string => {
    if (enabled) {
        return 'channels.settings_page.day_on';
    }

    return 'channels.settings_page.day_off';
};

const toggle = (day: number, enabled: boolean): void => {
    emit('change', withDayEnabled(props.schedule, day, enabled));
};

const remove = (day: number, time: string): void => {
    emit('change', withoutTime(props.schedule, day, time));
};

const replaceTime = (day: number, time: string, next: string): void => {
    if (next === time) {
        return;
    }

    emit('change', withTime(withoutTime(props.schedule, day, time), day, next));
};
</script>

<template>
    <div
        class="@container"
        data-testid="schedule-grid"
    >
        <div
            class="grid grid-cols-1 overflow-hidden rounded-lg border border-border bg-card @min-[63rem]:grid-cols-7"
        >
            <div
                v-for="entry in orderedSchedule"
                :key="entry.day"
                class="flex min-w-0 flex-col border-b border-border last:border-b-0 @min-[63rem]:border-e @min-[63rem]:border-b-0 @min-[63rem]:last:border-e-0"
                :data-testid="`schedule-day-${entry.day}`"
            >
                <div
                    class="flex items-center justify-between gap-4 px-4 py-3 @min-[63rem]:flex-col @min-[63rem]:justify-center @min-[63rem]:border-b @min-[63rem]:border-border @min-[63rem]:px-2 @min-[63rem]:py-6"
                >
                    <p
                        class="text-sm font-medium whitespace-nowrap text-foreground"
                    >
                        {{ dayName(entry.day) }}
                    </p>
                    <div class="flex h-6 max-w-full min-w-0 items-center">
                        <label
                            v-if="filled(entry.times)"
                            class="flex max-w-full min-w-0 cursor-pointer items-center gap-1 text-sm font-medium text-muted-foreground"
                        >
                            <span class="truncate leading-none">
                                {{ $t(dayStatusKey(entry.enabled)) }}
                            </span>
                            <Switch
                                size="sm"
                                :model-value="entry.enabled"
                                :aria-label="dayName(entry.day)"
                                :data-testid="`schedule-day-${entry.day}-toggle`"
                                @update:model-value="
                                    toggle(entry.day, Boolean($event))
                                "
                            />
                        </label>
                    </div>
                </div>

                <p
                    v-if="blank(entry.times)"
                    class="mx-4 mb-3 rounded-md border border-dashed border-border-strong px-3 py-2 text-center text-sm text-muted-foreground @min-[63rem]:mx-2 @min-[63rem]:mt-4 @min-[63rem]:mb-0"
                    :data-testid="`schedule-day-${entry.day}-empty`"
                >
                    {{ $t('channels.settings_page.day_empty') }}
                </p>

                <ul
                    class="flex flex-wrap gap-x-2 gap-y-2 px-4 pb-3 empty:hidden @min-[63rem]:flex-col @min-[63rem]:flex-nowrap @min-[63rem]:gap-0 @min-[63rem]:p-0 @min-[63rem]:py-4"
                    :class="{ 'opacity-50': !entry.enabled }"
                >
                    <PostingScheduleTime
                        v-for="time in entry.times"
                        :key="time"
                        :day="entry.day"
                        :day-name="dayName(entry.day)"
                        :time="time"
                        @change="replaceTime(entry.day, time, $event)"
                        @remove="remove(entry.day, time)"
                    />
                </ul>
            </div>
        </div>
    </div>
</template>
