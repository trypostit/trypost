<script setup lang="ts">
const props = defineProps<{ titleKey: string }>();

const title = `{{ __('${props.titleKey}') }}`;
</script>

<template>
  <table role="presentation" class="w-full mt-4">
    <tr>
      <td class="rounded-xl border border-solid border-border bg-muted p-5 sm:p-4">
        <p class="m-0 text-sm leading-5 font-semibold text-destructive-text"><Raw :content="title"></Raw></p>
        <p class="m-0 mt-1.5 text-sm leading-[22px] text-foreground"><slot /></p>
      </td>
    </tr>
  </table>
</template>
