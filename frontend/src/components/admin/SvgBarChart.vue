<template>
  <div class="space-y-3" role="img" :aria-label="description">
    <p class="text-sm text-muted-foreground">{{ description }}</p>
    <p v-if="!rows.length" class="rounded-md border border-dashed p-4 text-sm text-muted-foreground">
      Não existem dados disponíveis para este período.
    </p>
    <div v-for="row in rows" :key="row.label" class="grid grid-cols-[7rem_minmax(0,1fr)_3rem] items-center gap-3 text-sm">
      <span class="truncate">{{ row.label }}</span>
      <div class="h-4 overflow-hidden rounded bg-muted" :aria-label="`${row.label}: ${row.value}`">
        <div
          class="h-full rounded bg-sky-700"
          :style="{ width: `${Math.min(100, Math.max(0, (Number(row.value) / maximum) * 100))}%` }"
        />
      </div>
      <span class="text-right tabular-nums">{{ row.value }}</span>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
  rows: { type: Array, default: () => [] },
  description: { type: String, required: true },
})

const maximum = computed(() => Math.max(1, ...props.rows.map((row) => Number(row.value) || 0)))
</script>
