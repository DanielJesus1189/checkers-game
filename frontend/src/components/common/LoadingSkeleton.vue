<template>
  <div class="space-y-3" aria-label="A carregar">
    <div v-for="index in rows" :key="index" class="h-12 animate-pulse rounded-md bg-muted" />
  </div>
</template>

<script setup>
defineProps({
  rows: { type: Number, default: 5 },
})
</script>
