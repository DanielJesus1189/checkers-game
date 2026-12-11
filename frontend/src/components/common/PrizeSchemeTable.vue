<template>
  <div v-if="rows.length" class="overflow-x-auto rounded-lg border">
    <table class="w-full min-w-[22rem] text-left text-sm">
      <thead class="border-b bg-muted/50 text-muted-foreground">
        <tr>
          <th class="p-3">Etapa</th>
          <th class="p-3">Percentagem</th>
          <th class="p-3">Montante indicativo</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in rows" :key="row.key" class="border-b last:border-0">
          <td class="p-3 capitalize">{{ tournamentSchemeLabel(row.key) }}</td>
          <td class="p-3">{{ row.percentage }}%</td>
          <td class="p-3">{{ formatInteger(row.amount) }} {{ currencyLabel(row.amount) }}</td>
        </tr>
      </tbody>
    </table>
  </div>
  <p v-else class="text-sm text-muted-foreground">Não existe um esquema de prémios disponível.</p>
  <p v-if="rows.length" class="mt-3 text-xs text-muted-foreground">
    Os montantes são calculados a partir do esquema configurado; os pagamentos finais são determinados pela API.
  </p>
</template>

<script setup>
import { computed } from 'vue'

import { formatInteger, tournamentSchemeLabel } from '@/lib/formatters'

const props = defineProps({
  prizeScheme: { type: Object, default: () => ({}) },
  pool: { type: [Number, String], default: 0 },
  currencySymbol: { type: String, default: 'Coins' },
})

const rows = computed(() =>
  Object.entries(props.prizeScheme ?? {})
    .map(([key, value]) => {
      const percentage = Number(value)
      return {
        key,
        percentage,
        amount: Number.isFinite(percentage)
          ? Math.floor(((Number(props.pool) || 0) * percentage) / 100)
          : 0,
      }
    })
    .sort((left, right) => {
      const order = ['round1', 'round_de_16', 'quarterfinal', 'quarterfinals', 'semifinal', 'semifinals', 'champion']
      const leftIndex = order.indexOf(left.key)
      const rightIndex = order.indexOf(right.key)
      if (leftIndex === -1 && rightIndex === -1) return left.key.localeCompare(right.key)
      if (leftIndex === -1) return 1
      if (rightIndex === -1) return -1
      return leftIndex - rightIndex
    }),
)

const currencyLabel = (amount) => (Math.abs(Number(amount)) === 1 ? 'Coin' : props.currencySymbol)
</script>
