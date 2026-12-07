<script setup lang="ts">
import { IconX } from '@tabler/icons-vue';
import type { AcceptableValue } from 'reka-ui';
import { computed } from 'vue';

import PostingScheduleTimePartSelect from '@/components/app/channels/PostingScheduleTimePartSelect.vue';
import { Switch } from '@/components/ui/switch';
import date from '@/date';
import dayjs from '@/dayjs';
import { activeLocale } from '@/language';
import {
    withDayEnabled,
    withoutTime,
    withTime,
} from '@/lib/app/postingSchedule';
import { orderedWeekdays } from '@/preferences';
import type {
    PostingSchedule,
    TimePartOption,
} from '@/types/app/posting-schedule';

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

const testTime = (time: string): string => time.replace(':', '');

const twoDigits = (value: number): string => String(value).padStart(2, '0');

const hourOptions = computed<TimePartOption[]>(() =>
    Array.from({ length: 24 }, (_, hour) => ({
        value: twoDigits(hour),
        label: date.formatHourOption(twoDigits(hour)),
    })),
);

const minuteOptions: TimePartOption[] = Array.from({ length: 60 }, (_, minute) => ({
    value: twoDigits(minute),
    label: twoDigits(minute),
}));

const hourOf = (time: string): string => time.slice(0, 2);

const minuteOf = (time: string): string => time.slice(3, 5);

const toggle = (day: number, enabled: boolean): void => {
    emit('change', withDayEnabled(props.schedule, day, enabled));
};

const remove = (day: number, time: string): void => {
    emit('change', withoutTime(props.schedule, day, time));
};

const commitEdit = (
    day: number,
    time: string,
    part: 'hour' | 'minute',
    value: AcceptableValue,
): void => {
    const [hour, minute] = time.split(':');
    const next =
        part === 'hour' ? `${String(value)}:${minute}` : `${hour}:${String(value)}`;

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
                            v-if="entry.times.length > 0"
                            class="flex max-w-full min-w-0 cursor-pointer items-center gap-1 text-sm font-medium text-muted-foreground"
                        >
                            <span class="truncate leading-none">
                                {{
                                    entry.enabled
                                        ? $t('channels.settings_page.day_on')
                                        : $t('channels.settings_page.day_off')
                                }}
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
                    v-if="entry.times.length === 0"
                    class="mx-4 mb-3 rounded-md border border-dashed border-border-strong px-3 py-2 text-center text-sm text-muted-foreground @min-[63rem]:mx-2 @min-[63rem]:mt-4 @min-[63rem]:mb-0"
                    :data-testid="`schedule-day-${entry.day}-empty`"
                >
                    {{ $t('channels.settings_page.day_empty') }}
                </p>

                <ul
                    :class="[
                        'flex flex-wrap gap-x-2 gap-y-2 px-4 pb-3 empty:hidden @min-[63rem]:flex-col @min-[63rem]:flex-nowrap @min-[63rem]:gap-0 @min-[63rem]:p-0 @min-[63rem]:py-4',
                        entry.enabled ? '' : 'opacity-50',
                    ]"
                >
                    <li
                        v-for="time in entry.times"
                        :key="time"
                        class="group flex h-8 items-center justify-center @max-[63rem]:rounded-md @max-[63rem]:border @max-[63rem]:border-border @max-[63rem]:pe-1"
                        :data-testid="`schedule-day-${entry.day}-time-${testTime(time)}`"
                    >
                        <div class="flex items-center">
                            <PostingScheduleTimePartSelect
                                :value="hourOf(time)"
                                :label="date.formatHourPart(hourOf(time))"
                                :options="hourOptions"
                                :edit-label="
                                    $t('channels.settings_page.edit_hour', {
                                        time,
                                    })
                                "
                                :test-id="`schedule-day-${entry.day}-time-${testTime(time)}-hour`"
                                @change="commitEdit(entry.day, time, 'hour', $event)"
                            />
                            <span
                                class="px-0.5 text-sm font-medium text-muted-foreground"
                                >:</span
                            >
                            <PostingScheduleTimePartSelect
                                :value="minuteOf(time)"
                                :label="minuteOf(time)"
                                :options="minuteOptions"
                                :edit-label="
                                    $t('channels.settings_page.edit_minute', {
                                        time,
                                    })
                                "
                                :test-id="`schedule-day-${entry.day}-time-${testTime(time)}-minute`"
                                @change="commitEdit(entry.day, time, 'minute', $event)"
                            />
                            <span
                                v-if="date.formatMeridiem(time.slice(0, 2))"
                                class="ps-1 text-sm font-medium text-muted-foreground"
                                :data-testid="`schedule-day-${entry.day}-time-${testTime(time)}-meridiem`"
                                >{{ date.formatMeridiem(time.slice(0, 2)) }}</span
                            >
                        </div>

                        <button
                            type="button"
                            class="inline-flex size-6 shrink-0 items-center justify-center rounded-md text-muted-foreground opacity-0 transition-opacity duration-300 ease-in-out group-hover:opacity-100 hover:bg-accent hover:text-foreground focus-visible:opacity-100 [@media(hover:none)]:opacity-100"
                            :aria-label="`${dayName(entry.day)} — ${$t('channels.settings_page.remove_time', { time })}`"
                            :data-testid="`schedule-day-${entry.day}-time-${testTime(time)}-remove`"
                            @click="remove(entry.day, time)"
                        >
                            <IconX class="size-4" />
                        </button>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</template>
