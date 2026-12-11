<template>
  <div class="rounded-lg border border-dashed p-8 text-center">
    <h2 class="font-semibold">{{ title }}</h2>
    <p v-if="description" class="mt-2 text-sm text-muted-foreground">{{ description }}</p>
    <slot />
  </div>
</template>

<script setup>
defineProps({
  title: { type: String, required: true },
  description: { type: String, default: '' },
})
</script>
