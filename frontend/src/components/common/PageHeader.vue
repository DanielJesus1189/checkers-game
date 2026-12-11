<template>
  <header class="space-y-2">
    <p v-if="eyebrow" class="text-sm font-medium uppercase tracking-widest text-amber-600">
      {{ eyebrow }}
    </p>
    <h1 class="text-3xl font-bold">{{ title }}</h1>
    <p v-if="description" class="max-w-2xl text-muted-foreground">{{ description }}</p>
  </header>
</template>

<script setup>
defineProps({
  title: { type: String, required: true },
  eyebrow: { type: String, default: '' },
  description: { type: String, default: '' },
})
</script>
