<script setup lang="ts">
import type { PrimitiveProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import type { ButtonVariants } from "."
import { Primitive } from "reka-ui"
import { computed, useSlots } from "vue"
import { useCopyToClipboard } from "@/composables/useCopyToClipboard"
import { filled } from "@/lib/helpers"
import { cn } from "@/lib/utils"
import { buttonVariants } from "."
import { IconLoader } from "@tabler/icons-vue"

defineOptions({ inheritAttrs: false })

interface Props extends PrimitiveProps {
  variant?: ButtonVariants["variant"]
  size?: ButtonVariants["size"]
  class?: HTMLAttributes["class"]
  loading?: boolean
  copy?: string
  copySuccessMessage?: string
}

const props = withDefaults(defineProps<Props>(), {
  as: "button",
})

const slots = useSlots()

const { copied, copy } = useCopyToClipboard(
  () => props.copy,
  () => props.copySuccessMessage,
)

const showsCopiedSlot = computed((): boolean => {
  if (!copied.value) {
    return false
  }

  return filled(slots.copied)
})

const keepFocus = (event: MouseEvent): void => {
  event.preventDefault()
}

/** Safari refuses the clipboard when the click moves the focus out of a text field, so a copy button never takes it. */
const copyListeners = computed(() => {
  if (props.copy === undefined) {
    return {}
  }

  return { mousedown: keepFocus, click: copy }
})
</script>

<template>
  <slot v-if="showsCopiedSlot" name="copied" />
  <Primitive v-else data-slot="button" :data-variant="variant ?? 'default'" :as="as" :as-child="asChild"
    :class="cn(buttonVariants({ variant, size }), props.class, { 'opacity-25 cursor-not-allowed': loading })"
    :disabled="loading" v-bind="$attrs" v-on="copyListeners">
    <IconLoader v-if="loading" class="size-5 mx-4 animate-spin" />
    <slot v-else :copied="copied" />
  </Primitive>
</template>
