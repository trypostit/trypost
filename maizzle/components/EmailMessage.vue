<script setup lang="ts">
defineProps<{ authenticated?: boolean }>();
</script>

<template>
  <table role="presentation" class="w-full bg-canvas font-sans">
    <tr>
      <td align="center" class="px-4">
        <Raw><!--[if mso]><table role="presentation" width="552" align="center"><tr><td><![endif]--></Raw>
        <table role="presentation" align="center" class="w-full max-w-[552px]">
          <tr>
            <td class="py-8">
              <EmailHeader />
            </td>
          </tr>
          <tr>
            <td
              align="{{ $direction === 'rtl' ? 'right' : 'left' }}"
              class="rounded-xl border border-solid border-border bg-surface p-8 sm:p-6 text-base leading-6 text-foreground"
            >
              <slot />
            </td>
          </tr>
          <EmailFooter :authenticated="authenticated" />
        </table>
        <Raw><!--[if mso]></td></tr></table><![endif]--></Raw>
      </td>
    </tr>
  </table>
</template>
