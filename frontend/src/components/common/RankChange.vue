<template>
  <span v-if="hasValue" class="inline-flex items-center gap-1 font-medium" :class="changeClass">
    <template v-if="delta > 0">
      <span aria-hidden="true">↑</span><span>+{{ delta }}</span>
    </template>
    <template v-else-if="delta < 0">
      <span aria-hidden="true">↓</span><span>{{ delta }}</span>
    </template>
    <template v-else>
      <span aria-hidden="true">→</span><span>0</span>
    </template>
  </span>
  <span v-else class="text-muted-foreground">—</span>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
  value: { type: [Number, String], default: null },
})

const hasValue = computed(() => props.value !== null && props.value !== undefined && props.value !== '')
const delta = computed(() => Number(props.value) || 0)
const changeClass = computed(() => {
  if (delta.value > 0) return 'text-emerald-700'
  if (delta.value < 0) return 'text-red-700'
  return 'text-muted-foreground'
})
</script>
