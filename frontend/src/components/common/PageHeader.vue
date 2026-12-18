<template>
  <header class="space-y-2">
    <p v-if="eyebrow" class="text-xs font-semibold uppercase tracking-[0.14em] text-primary">
      {{ eyebrow }}
    </p>
    <h1 class="text-3xl font-semibold tracking-tight">{{ title }}</h1>
    <p v-if="description" class="max-w-2xl text-base leading-7 text-muted-foreground">
      {{ description }}
    </p>
  </header>
</template>

<script setup>
defineProps({
  title: { type: String, required: true },
  eyebrow: { type: String, default: '' },
  description: { type: String, default: '' },
})
</script>
