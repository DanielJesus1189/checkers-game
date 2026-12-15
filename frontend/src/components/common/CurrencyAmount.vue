<template>
  <span class="inline-flex items-baseline gap-1 font-medium tabular-nums">
    <span>{{ formatInteger(amount) }}</span>
    <span class="text-muted-foreground text-[0.85em]">{{ coinLabel }}</span>
  </span>
</template>

<script setup>
import { computed } from 'vue'
import { useCurrencyFormat } from '@/composables/useCurrencyFormat'
import { useSettingsStore } from '@/stores/settings'

const props = defineProps({
  amount: {
    type: [Number, String],
    required: true,
  },
})

const { formatInteger } = useCurrencyFormat()
const settingsStore = useSettingsStore()
const coinLabel = computed(() => {
  const amount = Math.abs(Number(props.amount) || 0)
  const name = settingsStore.currencyName
  if (amount === 1 && name) return name.endsWith('s') ? name.slice(0, -1) : name
  return settingsStore.currencySymbol || name || 'unidades'
})
</script>
