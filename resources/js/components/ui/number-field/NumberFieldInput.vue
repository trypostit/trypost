<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { NumberFieldInput } from "reka-ui"
import { cn } from "@/lib/utils"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <NumberFieldInput
    data-slot="input"
    :class="cn('h-full w-9 bg-transparent text-center text-sm text-foreground tabular-nums outline-none disabled:cursor-not-allowed disabled:opacity-50', props.class)"
  />
</template>
