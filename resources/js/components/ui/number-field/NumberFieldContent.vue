<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "@/lib/utils"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <div
    :class="cn(
      'flex h-8 w-fit items-center gap-0.5 rounded-md border border-input bg-card px-1 transition-[color,box-shadow] dark:bg-input/30',
      'has-[[data-slot=input]:focus-visible]:outline-2 has-[[data-slot=input]:focus-visible]:outline-offset-1 has-[[data-slot=input]:focus-visible]:outline-ring',
      props.class,
    )"
  >
    <slot />
  </div>
</template>
