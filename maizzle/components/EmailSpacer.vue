<script setup lang="ts">
defineProps<{ height: string }>();
</script>

<template>
  <div role="separator" :style="{ lineHeight: height }">&zwj;</div>
</template>
