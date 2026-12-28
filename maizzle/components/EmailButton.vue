<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
  href: string;
  variant?: 'primary' | 'secondary';
  size?: 'sm';
}>();

const variantClass = computed((): string => {
  if (props.variant === 'secondary') {
    return 'bg-surface border-border';
  }

  return 'bg-primary border-primary';
});

const sizeClass = computed((): string => {
  if (props.size === 'sm') {
    return 'px-4 py-2.5 text-sm leading-5 whitespace-nowrap sm:px-1.5 sm:text-xs';
  }

  return 'px-6 py-3 text-base leading-6';
});
</script>

<template>
  <div class="text-center">
    <a
      :href="href"
      class="border border-solid text-foreground text-center"
      :class="[variantClass, sizeClass]"
      style="display: inline-block; text-decoration: none; font-weight: 600; border-radius: 8px;"
    >
      <Outlook><i style="mso-font-width: 150%; mso-text-raise: 31px;" hidden>&emsp;</i></Outlook>
      <span style="mso-text-raise: 16px;"><slot /></span>
      <Outlook><i style="mso-font-width: 150%;" hidden>&emsp;&#8203;</i></Outlook>
    </a>
  </div>
</template>
