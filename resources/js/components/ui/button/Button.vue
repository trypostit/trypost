<script setup lang="ts">
import type { PrimitiveProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import type { ButtonVariants } from "."
import { Primitive } from "reka-ui"
import { computed, onBeforeUnmount, ref, useSlots } from "vue"
import { copyToClipboard, cn } from "@/lib/utils"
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

const COPIED_DURATION_MS = 2000

const copied = ref(false)
let copiedTimeout: ReturnType<typeof setTimeout> | undefined

const copyText = async (): Promise<void> => {
  const didCopy = await copyToClipboard(props.copy ?? "", props.copySuccessMessage, {
    showSuccessToast: props.copySuccessMessage !== undefined,
  })

  if (!didCopy) {
    return
  }

  clearTimeout(copiedTimeout)
  copied.value = true
  copiedTimeout = setTimeout(() => {
    copied.value = false
  }, COPIED_DURATION_MS)
}

onBeforeUnmount(() => clearTimeout(copiedTimeout))

const showsCopiedSlot = computed((): boolean => {
  if (!copied.value) {
    return false
  }

  return slots.copied !== undefined
})

/** Safari refuses the clipboard when the click moves the focus out of a text field, so a copy button never takes it. */
const copyListeners = computed(() => {
  if (props.copy === undefined) {
    return {}
  }

  return { mousedown: (event: MouseEvent) => event.preventDefault(), click: copyText }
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
