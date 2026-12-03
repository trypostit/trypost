<script setup lang="ts">
import type { PrimitiveProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import type { ButtonVariants } from "."
import { refAutoReset } from "@vueuse/core"
import { Primitive } from "reka-ui"
import { computed } from "vue"
import { filled } from "@/lib/helpers"
import { cn, copyToClipboard } from "@/lib/utils"
import { buttonVariants } from "."
import { IconLoader } from "@tabler/icons-vue"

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

const COPIED_DURATION_MS = 2000

const copied = refAutoReset(false, COPIED_DURATION_MS)

const copyText = async (text: string): Promise<void> => {
  const didCopy = await copyToClipboard(text, props.copySuccessMessage, {
    showSuccessToast: filled(props.copySuccessMessage),
  })

  if (didCopy) {
    copied.value = true
  }
}

const keepFocus = (event: MouseEvent): void => {
  event.preventDefault()
}

/** Safari refuses the clipboard when the click moves the focus out of a text field, so a copy button never takes it. */
const copyBindings = computed(() => {
  const text = props.copy

  if (text === undefined) {
    return {}
  }

  return { type: "button", onMousedown: keepFocus, onClick: () => copyText(text) }
})
</script>

<template>
  <Primitive data-slot="button" :data-variant="variant ?? 'default'" :as="as" :as-child="asChild"
    :class="cn(buttonVariants({ variant, size }), props.class, { 'opacity-25 cursor-not-allowed': loading })"
    :disabled="loading" v-bind="copyBindings">
    <IconLoader v-if="loading" class="size-5 mx-4 animate-spin" />
    <slot v-else :copied="copied" />
  </Primitive>
</template>
