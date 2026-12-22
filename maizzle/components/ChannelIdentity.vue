<script setup lang="ts">
const props = defineProps<{ platform: string; accountName: string }>();

const assignments = `@php
  $emailChannelPlatform = ${props.platform};
  $emailChannelName = ${props.accountName};
@endphp`;
</script>

<template>
  <Raw :content="assignments"></Raw>
  <table role="presentation" class="w-full">
    <tr>
      <td class="w-11 align-middle">
        <img src="{{ asset('images/accounts/'.$emailChannelPlatform->network().'.png') }}" width="32" height="32" alt="" class="block rounded-lg">
      </td>
      <td class="align-middle">
        <p class="m-0 text-base leading-5 font-semibold text-foreground"><Raw>{{ $emailChannelName }}</Raw></p>
        <Raw>@if($emailChannelName !== $emailChannelPlatform->label())</Raw>
          <p class="m-0 mt-0.5 text-[13px] leading-[18px] text-muted-foreground"><Raw>{{ $emailChannelPlatform->label() }}</Raw></p>
        <Raw>@endif</Raw>
      </td>
    </tr>
  </table>
</template>
