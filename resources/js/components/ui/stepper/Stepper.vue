<script setup lang="ts">
import { IconMinus, IconPlus } from "@tabler/icons-vue"
import { computed, useTemplateRef, type HTMLAttributes } from "vue"
import { Button } from "@/components/ui/button"
import { clamp } from "@/lib/helpers"
import { cn } from "@/lib/utils"

const props = withDefaults(defineProps<{
  min?: number
  max: number
  decreaseLabel: string
  increaseLabel: string
  valueLabel: string
  decreaseTestId?: string
  increaseTestId?: string
  valueTestId?: string
  class?: HTMLAttributes["class"]
}>(), {
  min: 1,
})

const model = defineModel<number>({ required: true })
const valueInput = useTemplateRef<HTMLInputElement>("valueInput")
const atMinimum = computed(() => model.value <= props.min)
const atMaximum = computed(() => model.value >= props.max)

const step = (delta: number): void => {
  model.value = clamp(model.value + delta, props.min, props.max)
}

const decrease = (): void => {
  step(-1)
}

const increase = (): void => {
  step(1)
}

const commitValue = (): void => {
  const input = valueInput.value

  if (!input) {
    return
  }

  if (!Number.isInteger(input.valueAsNumber)) {
    input.value = String(model.value)
    return
  }

  const next = clamp(input.valueAsNumber, props.min, props.max)
  input.value = String(next)

  if (next !== model.value) {
    model.value = next
  }
}

const blurValue = (): void => {
  valueInput.value?.blur()
}
</script>

<template>
  <div
    data-slot="stepper"
    :class="cn(
      'flex h-8 w-fit items-center overflow-hidden rounded-md border border-border-strong bg-card',
      'has-[>input:focus]:border-ring has-[>input:focus]:ring-2 has-[>input:focus]:ring-ring/30',
      props.class,
    )"
  >
    <Button
      type="button"
      variant="ghost"
      size="icon"
      class="rounded-none"
      :disabled="atMinimum"
      :aria-label="decreaseLabel"
      :data-testid="decreaseTestId"
      @click="decrease"
    >
      <IconMinus class="size-4" />
    </Button>
    <slot :value="model">
      <input
        ref="valueInput"
        type="number"
        inputmode="numeric"
        step="1"
        :min="min"
        :max="max"
        :value="model"
        :aria-label="valueLabel"
        :data-testid="valueTestId"
        class="h-full w-10 [appearance:textfield] bg-transparent px-1 text-center text-sm text-foreground tabular-nums outline-hidden [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
        @blur="commitValue"
        @keydown.enter.prevent="blurValue"
      />
    </slot>
    <Button
      type="button"
      variant="ghost"
      size="icon"
      class="rounded-none"
      :disabled="atMaximum"
      :aria-label="increaseLabel"
      :data-testid="increaseTestId"
      @click="increase"
    >
      <IconPlus class="size-4" />
    </Button>
  </div>
</template>
