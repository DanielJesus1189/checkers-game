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
  const abs = Math.abs(Number(props.amount) || 0)
  if (abs === 1) return 'Coin'
  return settingsStore.currencySymbol || settingsStore.currencyName || 'Coins'
})
</script>
