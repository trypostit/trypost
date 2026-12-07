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
    :class="cn('h-full w-10 bg-transparent px-1 text-center text-sm text-foreground tabular-nums outline-hidden disabled:cursor-not-allowed disabled:opacity-50', props.class)"
  />
</template>
