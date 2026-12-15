<template>
  <section class="space-y-6">
    <PageHeader title="Resumo administrativo" description="Indicadores globais da plataforma." />

    <div class="flex flex-wrap items-end justify-between gap-4">
      <DateRangePicker :model-value="range" @update:model-value="updateRange" @apply="applyRange" />
      <Button type="button" variant="outline" :disabled="store.statsLoading" @click="load">
        Atualizar
      </Button>
    </div>

    <p v-if="store.statsError" role="alert" class="text-sm text-destructive">
      {{ store.statsError }}
      <Button type="button" variant="link" class="h-auto p-0" @click="load">Tentar novamente</Button>
    </p>
    <LoadingSkeleton v-else-if="store.statsLoading && !store.stats" :rows="5" />

    <template v-if="store.stats">
      <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard label="Utilizadores" :value="number(stats.users?.total)" />
        <StatCard label="Novos utilizadores" :value="number(stats.users?.new_in_range)" />
        <StatCard label="Utilizadores bloqueados" :value="number(stats.users?.blocked)" />
        <StatCard label="Utilizadores ativos no período" :value="number(stats.users?.active_in_range)" />
        <StatCard label="Jogos no período" :value="number(stats.games?.total)" />
        <StatCard label="Depósitos" :value="formatEuro(economy.deposits_eur)" :detail="formatCoins(economy.deposits_coins)" />
        <StatCard label="Levantamentos" :value="formatEuro(economy.withdrawals_eur)" :detail="formatCoins(Math.abs(Number(economy.withdrawals_coins) || 0))" />
        <StatCard label="Receita de comissões" :value="formatCoins(economy.platform_fee_coins)" />
        <StatCard :label="`Moeda em circulação (${settingsStore.currencySymbol || settingsStore.currencyName || 'unidades'})`" :value="formatCoins(economy.total_coins_in_circulation)" />
      </div>

      <div class="grid gap-4">
        <Card>
          <CardHeader><CardTitle>Jogos por tipo</CardTitle></CardHeader>
          <CardContent>
            <SvgBarChart :rows="gameTypeRows" description="Contagem de jogos por tipo no intervalo selecionado." />
          </CardContent>
        </Card>
      </div>

      <div class="grid gap-4 xl:grid-cols-2">
        <Card>
          <CardHeader><CardTitle>10 melhores por classificação</CardTitle></CardHeader>
          <CardContent><TopPlayersTable :rows="stats.top_10_by_rank" value-key="rank" value-label="Classificação" /></CardContent>
        </Card>
        <Card>
          <CardHeader><CardTitle>10 melhores por vitórias</CardTitle></CardHeader>
          <CardContent><TopPlayersTable :rows="stats.top_10_by_wins_in_range" value-key="wins_count" value-label="Vitórias" /></CardContent>
        </Card>
        <Card>
          <CardHeader><CardTitle>Torneios por estado</CardTitle></CardHeader>
          <CardContent>
            <table class="w-full text-left text-sm">
              <thead><tr class="border-b"><th class="p-2">Estado</th><th class="p-2">Quantidade</th></tr></thead>
              <tbody>
                <tr v-for="(count, status) in stats.tournaments_by_status" :key="status" class="border-b">
                  <td class="p-2">{{ tournamentStatusLabels[status] ?? status }}</td><td class="p-2">{{ count }}</td>
                </tr>
                <tr v-if="!Object.keys(stats.tournaments_by_status ?? {}).length"><td colspan="2" class="p-3 text-muted-foreground">Sem torneios.</td></tr>
              </tbody>
            </table>
          </CardContent>
        </Card>
      </div>
    </template>
  </section>
</template>

<script setup>
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import StatCard from '@/components/admin/StatCard.vue'
import SvgBarChart from '@/components/admin/SvgBarChart.vue'
import TopPlayersTable from '@/components/admin/TopPlayersTable.vue'
import DateRangePicker from '@/components/admin/DateRangePicker.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { formatEuro, formatInteger } from '@/lib/formatters'
import { useCurrencyFormat } from '@/composables/useCurrencyFormat'
import { gameTypeLabels, tournamentStatusLabels } from '@/lib/labels'
import { useAdminStore } from '@/stores/admin'
import { useSettingsStore } from '@/stores/settings'

const store = useAdminStore()
const settingsStore = useSettingsStore()
const route = useRoute()
const router = useRouter()
const { formatCoins } = useCurrencyFormat()
const syncingUrl = ref(false)
const asDate = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
const today = asDate(new Date())
const range = reactive({
  from: typeof route.query.from === 'string' ? route.query.from : '',
  to: typeof route.query.to === 'string' ? route.query.to : '',
  preset: typeof route.query.preset === 'string' ? route.query.preset : '30',
})

if (!range.from || !range.to) {
  const start = new Date()
  start.setDate(start.getDate() - 29)
  range.from = asDate(start)
  range.to = today
}

const stats = computed(() => store.stats ?? {})
const economy = computed(() => stats.value.economy ?? {})
const gameTypeRows = computed(() =>
  Object.entries(stats.value.games?.by_type ?? {}).map(([type, value]) => ({
    label: gameTypeLabels[type] ?? type,
    value,
  })),
)
const number = (value) => formatInteger(value)

const updateRange = (value) => {
  Object.assign(range, value)
}
const load = async () => {
  await store.loadStats({ from: range.from, to: range.to }).catch(() => {})
}
const applyRange = async () => {
  syncingUrl.value = true
  try {
    await router.replace({ query: { ...route.query, from: range.from, to: range.to, preset: range.preset } })
  } finally {
    await nextTick()
    syncingUrl.value = false
  }
  await load()
}

onMounted(load)
watch(() => route.query, () => {
  if (syncingUrl.value) return
  if (typeof route.query.from === 'string') range.from = route.query.from
  if (typeof route.query.to === 'string') range.to = route.query.to
  if (typeof route.query.preset === 'string') range.preset = route.query.preset
  load()
}, { deep: true })
</script>
