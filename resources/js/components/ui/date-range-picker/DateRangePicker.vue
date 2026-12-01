<script setup lang="ts">
import { CalendarDate, getLocalTimeZone, type DateValue } from "@internationalized/date"
import { createReusableTemplate, unrefElement } from "@vueuse/core"
import type { DateRange } from "reka-ui"
import { computed, ref, shallowRef, useTemplateRef, watch } from "vue"
import BottomSheet from "@/components/app/BottomSheet.vue"
import { Button } from "@/components/ui/button"
import { Popover, PopoverAnchor, PopoverContent, PopoverTrigger } from "@/components/ui/popover"
import { RangeCalendar } from "@/components/ui/range-calendar"
import { useBelowBreakpoint } from "@/composables/app/useBreakpoint"
import { useCalendarLocale } from "@/composables/app/useCalendarLocale"
import date from "@/date"
import dayjs from "@/dayjs"
import { filled, transform } from "@/lib/helpers"

type Days = { start: Date, end: Date }
type CalendarDays = { start: CalendarDate, end: CalendarDate }
type Side = "start" | "end"
type Preset = { key: string, days: () => CalendarDays }

const props = withDefaults(defineProps<{
  modelValue: Days
  minDate?: Date
  maxDate?: Date
  sheetBelowSm?: boolean
  /** Opened only through `v-model:open`, as from a menu item, with no button of its own. */
  withoutTrigger?: boolean
  /** The calendar lines up with this element instead of the button, opening toward the page from the side it sits on. */
  anchor?: HTMLElement | null
}>(), {
  sheetBelowSm: false,
  withoutTrigger: false,
})

const emit = defineEmits<{
  "update:modelValue": [value: Days]
}>()

const isOpen = defineModel<boolean>("open", { default: false })

const [DefinePanel, ReusePanel] = createReusableTemplate()
const [DefineMonth, ReuseMonth] = createReusableTemplate<{ fill?: boolean }>()

/** The phone sheet's month: every day stretched over the card, like the calendar's period sheet. */
const FILLED_MONTH = [
  "w-full p-0",
  "[&_[data-slot=range-calendar-header]]:justify-start [&_[data-slot=range-calendar-header]]:gap-2",
  "[&_[data-slot=range-calendar-heading]]:order-first [&_[data-slot=range-calendar-heading]]:me-auto [&_[data-slot=range-calendar-heading]]:text-base",
  "[&_[data-slot=range-calendar-grid]]:w-full",
  "[&_[data-slot=range-calendar-head-cell]]:flex-1 [&_[data-slot=range-calendar-head-cell]]:text-xs",
  "[&_[data-slot=range-calendar-grid-row]]:mt-1",
  "[&_[data-slot=range-calendar-cell]]:flex [&_[data-slot=range-calendar-cell]]:flex-1 [&_[data-slot=range-calendar-cell]]:justify-center",
  "[&_[data-slot=range-calendar-trigger]]:size-10 [&_[data-slot=range-calendar-trigger]]:text-base",
].join(" ")

const calendarLocale = useCalendarLocale()
const belowSm = useBelowBreakpoint("sm")

const toCalendarDate = (day: Date | dayjs.Dayjs): CalendarDate => {
  const value = dayjs(day)

  return new CalendarDate(value.year(), value.month() + 1, value.date())
}

const toDate = (day: DateValue): Date => day.toDate(getLocalTimeZone())

const between = (start: dayjs.Dayjs, end: dayjs.Dayjs): CalendarDays => ({
  start: toCalendarDate(start),
  end: toCalendarDate(end),
})

const toCalendarDays = (days: Days): CalendarDays => between(dayjs(days.start), dayjs(days.end))

const selection = shallowRef<DateRange>(toCalendarDays(props.modelValue))

const asSheet = computed((): boolean => {
  if (!props.sheetBelowSm) {
    return false
  }

  return belowSm.value
})

const numberOfMonths = computed((): number => {
  if (belowSm.value) {
    return 1
  }

  return 2
})

const minimum = computed((): CalendarDate | undefined => transform(props.minDate, toCalendarDate, undefined))
const maximum = computed((): CalendarDate | undefined => transform(props.maxDate, toCalendarDate, undefined))

const latestDay = computed((): dayjs.Dayjs => {
  const today = date.userNow().startOf("day")

  if (!filled(props.maxDate)) {
    return today
  }

  const maxDay = dayjs(props.maxDate).startOf("day")

  if (maxDay.isBefore(today)) {
    return maxDay
  }

  return today
})

const lastDays = (days: number): CalendarDays => between(latestDay.value.subtract(days - 1, "day"), latestDay.value)

const lastMonths = (months: number): CalendarDays => between(latestDay.value.subtract(months, "month"), latestDay.value)

const dayAgo = (days: number): CalendarDays => {
  const day = date.userNow().subtract(days, "day")

  return between(day, day)
}

const wholeMonth = (monthsAgo: number): CalendarDays => {
  const month = date.userNow().subtract(monthsAgo, "month")

  return between(month.startOf("month"), month.endOf("month"))
}

const wholeYear = (yearsAgo: number): CalendarDays => {
  const year = date.userNow().subtract(yearsAgo, "year")

  return between(year.startOf("year"), year.endOf("year"))
}

const PRESET_GROUPS: Preset[][] = [
  [
    { key: "today", days: () => dayAgo(0) },
    { key: "yesterday", days: () => dayAgo(1) },
  ],
  [
    { key: "last_7_days", days: () => lastDays(7) },
    { key: "last_30_days", days: () => lastDays(30) },
    { key: "last_3_months", days: () => lastMonths(3) },
    { key: "last_6_months", days: () => lastMonths(6) },
    { key: "last_12_months", days: () => between(latestDay.value.subtract(12, "month").add(1, "day"), latestDay.value) },
  ],
  [
    { key: "this_month", days: () => wholeMonth(0) },
    { key: "last_month", days: () => wholeMonth(1) },
    { key: "year_to_date", days: () => between(date.userNow().startOf("year"), date.userNow()) },
    { key: "last_year", days: () => wholeYear(1) },
  ],
]

const isBeforeMinimum = (day: CalendarDate): boolean => {
  if (!filled(minimum.value)) {
    return false
  }

  return day.compare(minimum.value) < 0
}

const isAfterMaximum = (day: CalendarDate): boolean => {
  if (!filled(maximum.value)) {
    return false
  }

  return day.compare(maximum.value) > 0
}

const reachesBounds = (days: CalendarDays): boolean => {
  if (isBeforeMinimum(days.end)) {
    return false
  }

  return !isAfterMaximum(days.start)
}

const presetGroups = computed((): Preset[][] =>
  PRESET_GROUPS
    .map((group) => group.filter((preset) => reachesBounds(preset.days())))
    .filter((group) => filled(group)),
)

const presetLabelKey = (preset: Preset): string => `common.date_range_picker.${preset.key}`

const withinBounds = (day: CalendarDate): CalendarDate => {
  if (filled(minimum.value) && isBeforeMinimum(day)) {
    return minimum.value
  }

  if (filled(maximum.value) && isAfterMaximum(day)) {
    return maximum.value
  }

  return day
}

const applyPreset = (preset: Preset): void => {
  const days = preset.days()

  selection.value = { start: withinBounds(days.start), end: withinBounds(days.end) }
  isOpen.value = false
}

const daysKey = (range: DateRange): string => `${range.start}|${range.end}`

watch(() => props.modelValue, (days) => {
  const calendarDays = toCalendarDays(days)

  if (daysKey(calendarDays) === daysKey(selection.value)) {
    return
  }

  selection.value = calendarDays
})

watch(selection, ({ start, end }) => {
  if (!filled(start) || !filled(end)) {
    return
  }

  emit("update:modelValue", { start: toDate(start), end: toDate(end) })
})

const trigger = useTemplateRef("trigger")
const side = ref<Side>("start")

const alignedElement = (): HTMLElement | null => {
  if (filled(props.anchor)) {
    return props.anchor
  }

  const triggerElement = unrefElement(trigger)

  if (triggerElement instanceof HTMLElement) {
    return triggerElement
  }

  return null
}

const sideOfPage = (element: HTMLElement): Side => {
  const box = element.getBoundingClientRect()

  if (box.left + box.width / 2 > window.innerWidth / 2) {
    return "end"
  }

  return "start"
}

watch(isOpen, (open) => {
  const element = alignedElement()

  if (!open || !filled(element)) {
    return
  }

  side.value = sideOfPage(element)
})
</script>

<template>
  <DefineMonth v-slot="{ fill }">
    <RangeCalendar
      v-model="selection"
      initial-focus
      :class="{ [FILLED_MONTH]: fill }"
      :locale="calendarLocale"
      :number-of-months="numberOfMonths"
      :min-value="minimum"
      :max-value="maximum"
    />
  </DefineMonth>

  <DefinePanel>
    <div class="flex flex-col sm:flex-row">
      <div class="hidden flex-col border-b border-border py-2 sm:flex sm:w-[170px] sm:shrink-0 sm:border-r sm:border-b-0">
        <template v-for="(group, groupIndex) in presetGroups" :key="groupIndex">
          <div v-if="groupIndex > 0" class="my-1 border-t border-border" />
          <div class="space-y-0.5 px-2">
            <Button
              v-for="preset in group"
              :key="preset.key"
              :data-testid="`date-range-preset-${preset.key}`"
              variant="ghost"
              size="sm"
              class="h-7 w-full justify-start text-xs font-medium text-muted-foreground hover:bg-accent hover:text-accent-foreground"
              @click="applyPreset(preset)"
            >
              {{ $t(presetLabelKey(preset)) }}
            </Button>
          </div>
        </template>
      </div>

      <div class="flex shrink-0 justify-center">
        <ReuseMonth />
      </div>
    </div>
  </DefinePanel>

  <Popover v-model:open="isOpen">
    <PopoverAnchor v-if="filled(anchor)" :reference="anchor" as-child />
    <PopoverTrigger v-if="!withoutTrigger" ref="trigger" as-child>
      <slot name="trigger" />
    </PopoverTrigger>
    <PopoverContent v-if="!asSheet" class="w-auto p-0" :align="side" sticky="always" :collision-padding="16">
      <ReusePanel />
    </PopoverContent>
  </Popover>
  <BottomSheet
    v-if="asSheet"
    v-model:open="isOpen"
    :title="$t('common.date_range_picker.placeholder')"
    :show-header="false"
    handle
    test-id="date-range-picker-sheet"
    content-class="bg-muted px-4 pb-[max(1.5rem,env(safe-area-inset-bottom))]"
  >
    <p class="mb-4 text-center text-base font-emphasis text-foreground">
      {{ $t('common.date_range_picker.placeholder') }}
    </p>
    <div class="rounded-xl bg-card p-4" data-testid="date-range-picker-month">
      <ReuseMonth :fill="true" />
    </div>
  </BottomSheet>
</template>
