<template>
  <article class="rounded-lg border bg-card p-4">
    <h2 class="text-sm font-medium text-muted-foreground">{{ label }}</h2>
    <p class="mt-2 text-2xl font-semibold tabular-nums">{{ value }}</p>
    <p v-if="detail" class="mt-1 text-xs text-muted-foreground">{{ detail }}</p>
  </article>
</template>

<script setup>
defineProps({
  label: { type: String, required: true },
  value: { type: [String, Number], required: true },
  detail: { type: String, default: '' },
})
</script>
