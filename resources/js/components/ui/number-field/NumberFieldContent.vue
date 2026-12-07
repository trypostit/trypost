<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { ButtonGroup } from "@/components/ui/button-group"
import { cn } from "@/lib/utils"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <ButtonGroup :class="cn('h-8', props.class)">
    <slot />
  </ButtonGroup>
</template>
