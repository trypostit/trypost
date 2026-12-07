<script setup lang="ts">
import type { NumberFieldIncrementProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { IconPlus } from "@tabler/icons-vue"
import { reactiveOmit } from "@vueuse/core"
import { NumberFieldIncrement, useForwardProps } from "reka-ui"
import { buttonVariants } from "@/components/ui/button"
import { cn } from "@/lib/utils"

const props = defineProps<NumberFieldIncrementProps & { class?: HTMLAttributes["class"] }>()

const delegatedProps = reactiveOmit(props, "class")

const forwarded = useForwardProps(delegatedProps)
</script>

<template>
  <NumberFieldIncrement data-slot="increment" v-bind="forwarded" :class="cn(buttonVariants({ variant: 'ghost', size: 'icon' }), 'rounded-none', props.class)">
    <slot>
      <IconPlus class="size-4" />
    </slot>
  </NumberFieldIncrement>
</template>
