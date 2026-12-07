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
      'flex h-8 w-fit items-center overflow-hidden rounded-md border border-border-strong bg-card',
      'has-[[data-slot=input]:focus]:border-ring has-[[data-slot=input]:focus]:ring-2 has-[[data-slot=input]:focus]:ring-ring/30',
      props.class,
    )"
  >
    <slot />
  </div>
</template>
