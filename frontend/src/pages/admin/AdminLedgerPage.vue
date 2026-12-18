<template>
  <section class="space-y-6">
    <PageHeader title="Livro-razão" description="Consulta movimentos, totais e reconciliação das carteiras." />

    <FilterBar :loading="store.ledgerLoading" @apply="applyFilters">
      <label class="grid gap-1 text-sm">Tipo
        <select v-model="filters.type" class="h-9 rounded-md border bg-background px-3"><option value="">Todos</option><option v-for="(label, key) in transactionTypeLabels" :key="key" :value="key">{{ label }}</option></select>
      </label>
      <label class="grid gap-1 text-sm">Estado
        <select v-model="filters.status" class="h-9 rounded-md border bg-background px-3"><option value="">Todos</option><option v-for="(label, key) in transactionStatusLabels" :key="key" :value="key">{{ label }}</option></select>
      </label>
      <label class="grid gap-1 text-sm">ID do utilizador<Input v-model="filters.user_id" type="number" min="1" /></label>
      <label class="grid gap-1 text-sm">ID do jogo<Input v-model="filters.game_id" type="number" min="1" /></label>
      <label class="grid gap-1 text-sm">ID do torneio<Input v-model="filters.tournament_id" type="number" min="1" /></label>
      <label class="grid gap-1 text-sm">Data inicial<Input v-model="filters.date_from" type="date" /></label>
      <label class="grid gap-1 text-sm">Data final<Input v-model="filters.date_to" type="date" /></label>
      <label class="grid gap-1 text-sm">Montante mín. ({{ currencyLabel }})<Input v-model="filters.amount_min" type="number" /></label>
      <label class="grid gap-1 text-sm">Montante máx. ({{ currencyLabel }})<Input v-model="filters.amount_max" type="number" /></label>
      <template #actions>
        <Button type="button" variant="outline" @click="clearFilters">Limpar</Button>
        <Button type="button" variant="outline" :disabled="exporting" @click="exportCsv">{{ exporting ? 'A exportar…' : 'Exportar CSV' }}</Button>
      </template>
    </FilterBar>

    <p v-if="exportError" role="alert" class="text-sm text-destructive">{{ exportError }}</p>
    <div v-if="store.ledgerTotals" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <StatCard label="Créditos" :value="coins(store.ledgerTotals.credits)" />
      <StatCard label="Débitos" :value="coins(store.ledgerTotals.debits)" />
      <StatCard label="Comissões" :value="coins(store.ledgerTotals.fees)" />
      <StatCard label="Movimentos" :value="formatInteger(store.ledgerTotals.count)" />
    </div>

    <Card>
      <CardHeader class="flex flex-wrap items-center justify-between gap-3">
        <CardTitle>Reconciliação</CardTitle>
        <Button type="button" variant="outline" :disabled="store.reconciliationLoading" @click="reconcile">
          {{ store.reconciliationLoading ? 'A verificar…' : 'Executar reconciliação' }}
        </Button>
      </CardHeader>
      <CardContent class="space-y-3">
        <p v-if="store.reconciliationError" role="alert" class="text-sm text-destructive">{{ store.reconciliationError }}</p>
        <p v-else-if="store.reconciliation" :class="store.reconciliation.ok ? 'text-emerald-700' : 'text-destructive'">
          {{ store.reconciliation.ok ? 'Reconciliação concluída: não foram encontradas inconsistências nem pagamentos pendentes.' : `Foram encontradas ${store.reconciliation.inconsistencies?.length ?? 0} inconsistências e ${store.reconciliation.pending_transactions?.length ?? 0} pagamentos pendentes.` }}
          <span class="text-xs text-muted-foreground">Verificação executada em {{ reconciliationTime }} (hora local).</span>
        </p>
        <p class="text-xs text-muted-foreground">Verificação apenas de leitura; não altera saldos nem movimentos.</p>
        <div v-if="store.reconciliation?.inconsistencies?.length" class="overflow-x-auto">
          <table class="w-full min-w-[32rem] text-left text-sm">
            <thead><tr class="border-b"><th class="p-2">Utilizador</th><th class="p-2">Tipo</th><th class="p-2">Esperado</th><th class="p-2">Atual</th></tr></thead>
            <tbody><tr v-for="(item, index) in store.reconciliation.inconsistencies" :key="`${item.user_id}-${index}`" class="border-b">
              <td class="p-2"><RouterLink :to="{ name: 'admin-user-detail', params: { id: item.user_id } }" class="underline">#{{ item.user_id }}</RouterLink></td>
              <td class="p-2">{{ item.type }}</td><td class="p-2"><CurrencyAmount :amount="item.expected" /></td><td class="p-2"><CurrencyAmount :amount="item.actual" /></td>
            </tr></tbody>
          </table>
        </div>
        <div v-if="store.reconciliation?.pending_transactions?.length" class="overflow-x-auto">
          <h3 class="mb-2 text-sm font-medium">Pagamentos por reconciliar</h3>
          <table class="w-full min-w-[32rem] text-left text-sm">
            <thead><tr class="border-b"><th class="p-2">Transação</th><th class="p-2">Utilizador</th><th class="p-2">Tipo</th><th class="p-2">Criada</th><th class="p-2">Montante</th></tr></thead>
            <tbody><tr v-for="transaction in store.reconciliation.pending_transactions" :key="transaction.id" class="border-b">
              <td class="p-2"><Button type="button" variant="link" class="h-auto p-0" @click="showTransaction(transaction.id)">#{{ transaction.id }}</Button></td>
              <td class="p-2"><RouterLink :to="{ name: 'admin-user-detail', params: { id: transaction.user_id } }" class="underline">{{ transaction.nickname || `#${transaction.user_id}` }}</RouterLink></td>
              <td class="p-2">{{ transactionTypeLabels[transaction.type] ?? transaction.type }}</td>
              <td class="p-2">{{ formatDateTime(transaction.created_at) }}</td>
              <td class="p-2"><CurrencyAmount :amount="transaction.amount" /></td>
            </tr></tbody>
          </table>
        </div>
      </CardContent>
    </Card>

    <p v-if="store.ledgerError" role="alert" class="text-sm text-destructive">
      {{ store.ledgerError }} <Button type="button" variant="link" class="h-auto p-0" @click="load">Tentar novamente</Button>
    </p>
    <LoadingSkeleton v-else-if="store.ledgerLoading" :rows="5" />
    <EmptyState v-else-if="!store.ledger.length" title="Sem movimentos" description="Não existem movimentos para os filtros selecionados." />
    <template v-else>
      <div class="hidden overflow-x-auto rounded-lg border md:block">
        <table class="w-full min-w-[72rem] text-left text-sm">
          <thead class="bg-muted/50"><tr>
            <th class="p-3"><button class="button-quiet underline" @click="sortBy('created_at')">Data</button></th><th class="p-3">Utilizador</th><th class="p-3">Tipo</th><th class="p-3">Estado</th>
            <th class="p-3"><button class="button-quiet underline" @click="sortBy('amount')">Montante</button></th><th class="p-3">Comissão</th><th class="p-3">Valor (€)</th>
            <th class="p-3">Método</th><th class="p-3">Jogo / torneio</th><th class="p-3">Referência</th><th class="p-3">Saldo após</th><th class="p-3">Detalhe</th>
          </tr></thead>
          <tbody><tr v-for="tx in store.ledger" :key="tx.id" class="border-t">
            <td class="p-3">{{ formatDateTime(tx.created_at) }}</td>
            <td class="p-3"><RouterLink :to="{ name: 'admin-user-detail', params: { id: tx.user_id } }" class="underline">{{ tx.user?.nickname || `#${tx.user_id}` }}</RouterLink></td>
            <td class="p-3">{{ transactionTypeLabels[tx.type] ?? tx.type }}</td><td class="p-3">{{ transactionStatusLabels[tx.status] ?? tx.status }}</td>
            <td class="p-3"><CurrencyAmount :amount="tx.amount" /></td><td class="p-3"><CurrencyAmount :amount="tx.fee" /></td>
            <td class="p-3">{{ tx.euro_value === null ? '—' : formatEuro(tx.euro_value) }}</td>
            <td class="p-3">{{ paymentTypeLabels[tx.payment_type] ?? tx.payment_type ?? '—' }}</td>
            <td class="p-3">
              <RouterLink v-if="tx.game_id" :to="{ name: 'game-detail', params: { id: tx.game_id } }" class="underline">Jogo #{{ tx.game_id }}</RouterLink>
              <RouterLink v-else-if="tx.tournament_id" :to="{ name: 'tournament-detail', params: { id: tx.tournament_id } }" class="underline">Torneio #{{ tx.tournament_id }}</RouterLink>
              <span v-else>—</span>
            </td>
            <td class="p-3">{{ maskReference(tx.payment_reference) }}</td><td class="p-3"><CurrencyAmount :amount="tx.balance_after" /></td>
            <td class="p-3"><Button type="button" variant="link" class="h-auto p-0" @click="showTransaction(tx.id)">Abrir</Button></td>
          </tr></tbody>
        </table>
      </div>
      <div class="grid gap-3 md:hidden">
        <article v-for="tx in store.ledger" :key="tx.id" class="space-y-2 rounded-lg border p-4 text-sm">
          <div class="flex justify-between gap-2"><span class="font-medium">{{ transactionTypeLabels[tx.type] ?? tx.type }}</span><span>{{ formatDateTime(tx.created_at) }}</span></div>
          <RouterLink :to="{ name: 'admin-user-detail', params: { id: tx.user_id } }" class="underline">{{ tx.user?.nickname || `Utilizador #${tx.user_id}` }}</RouterLink>
          <p>Montante: <CurrencyAmount :amount="tx.amount" /> · Comissão: <CurrencyAmount :amount="tx.fee" /></p>
          <p v-if="tx.payment_type">Método: {{ paymentTypeLabels[tx.payment_type] ?? tx.payment_type }}</p>
          <p>Estado: {{ transactionStatusLabels[tx.status] ?? tx.status }} · Saldo após: <CurrencyAmount :amount="tx.balance_after" /></p>
          <Button type="button" variant="link" class="h-auto p-0" @click="showTransaction(tx.id)">Ver detalhe</Button>
        </article>
      </div>
      <PaginationControls :current-page="Number(store.ledgerMeta.current_page ?? 1)" :last-page="Number(store.ledgerMeta.last_page ?? 1)" @change="changePage" />
    </template>

    <div v-if="store.transaction || store.transactionLoading || store.transactionError" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="store.transaction = null; store.transactionError = ''">
      <section role="dialog" aria-modal="true" aria-labelledby="transaction-title" class="max-h-[90vh] w-full max-w-lg space-y-4 overflow-y-auto rounded-lg border bg-background p-6">
        <h2 id="transaction-title" class="text-xl font-semibold">Detalhe da transação</h2>
        <p v-if="store.transactionLoading">A carregar…</p>
        <p v-else-if="store.transactionError" role="alert" class="text-destructive">{{ store.transactionError }}</p>
        <dl v-else-if="store.transaction" class="grid grid-cols-2 gap-3 text-sm">
          <dt>ID</dt><dd>{{ store.transaction.id }}</dd><dt>Utilizador</dt><dd><RouterLink :to="{ name: 'admin-user-detail', params: { id: store.transaction.user_id } }" class="underline">#{{ store.transaction.user_id }}</RouterLink></dd>
          <dt>Tipo</dt><dd>{{ transactionTypeLabels[store.transaction.type] ?? store.transaction.type }}</dd><dt>Estado</dt><dd>{{ transactionStatusLabels[store.transaction.status] ?? store.transaction.status }}</dd>
          <dt>Montante</dt><dd><CurrencyAmount :amount="store.transaction.amount" /></dd><dt>Comissão</dt><dd><CurrencyAmount :amount="store.transaction.fee" /></dd>
          <dt>Valor em euros</dt><dd>{{ store.transaction.euro_value === null ? '—' : formatEuro(store.transaction.euro_value) }}</dd>
          <dt>Método</dt><dd>{{ paymentTypeLabels[store.transaction.payment_type] ?? store.transaction.payment_type ?? '—' }}</dd>
          <dt>Referência</dt><dd>{{ maskReference(store.transaction.payment_reference) }}</dd><dt>Motivo</dt><dd>{{ store.transaction.failure_reason || '—' }}</dd>
        </dl>
        <div class="flex justify-end"><Button type="button" variant="outline" @click="store.transaction = null; store.transactionError = ''">Fechar</Button></div>
      </section>
    </div>
  </section>
</template>

<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { toast } from 'vue-sonner'

import StatCard from '@/components/admin/StatCard.vue'
import CurrencyAmount from '@/components/common/CurrencyAmount.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import FilterBar from '@/components/common/FilterBar.vue'
import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import PaginationControls from '@/components/common/PaginationControls.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { useUrlFilters } from '@/composables/useUrlFilters'
import { formatDateTime, formatEuro, formatInteger } from '@/lib/formatters'
import { paymentTypeLabels, transactionStatusLabels, transactionTypeLabels } from '@/lib/labels'
import { useAdminStore } from '@/stores/admin'
import { useAPIStore } from '@/stores/api'
import { useSettingsStore } from '@/stores/settings'

const store = useAdminStore()
const apiStore = useAPIStore()
const settingsStore = useSettingsStore()
const route = useRoute()
const syncingUrl = ref(false)
const { filters, syncToUrl } = useUrlFilters({
  type: '', status: '', user_id: '', game_id: '', tournament_id: '', date_from: '', date_to: '',
  amount_min: '', amount_max: '', sort: 'created_at', direction: 'desc', page: '1',
})
const exporting = ref(false)
const exportError = ref('')
const reconciliationTime = ref('')
const currencyLabel = computed(() => settingsStore.currencySymbol || settingsStore.currencyName || 'unidades')
const params = () => Object.fromEntries(Object.entries(filters).filter(([key, value]) => key !== 'page' && value !== ''))
const coins = (amount) => `${formatInteger(amount)} ${currencyLabel.value}`
const maskReference = (value) => {
  if (!value) return '—'
  const text = String(value)
  return text.length <= 4 ? '••••' : `${'•'.repeat(Math.min(12, text.length - 4))}${text.slice(-4)}`
}
const load = async () => {
  await store.loadLedger({ ...params(), page: filters.page || 1, per_page: 15 }).catch(() => {})
}
const applyFilters = async () => {
  filters.page = '1'
  await syncUrlAndLoad()
}
const syncUrlAndLoad = async () => {
  syncingUrl.value = true
  try {
    await syncToUrl()
  } finally {
    await nextTick()
    syncingUrl.value = false
  }
  await load()
}
const clearFilters = async () => {
  Object.assign(filters, { type: '', status: '', user_id: '', game_id: '', tournament_id: '', date_from: '', date_to: '', amount_min: '', amount_max: '', sort: 'created_at', direction: 'desc', page: '1' })
  await applyFilters()
}
const changePage = async (page) => {
  filters.page = String(page)
  await syncUrlAndLoad()
}
const sortBy = async (field) => {
  filters.direction = filters.sort === field && filters.direction === 'asc' ? 'desc' : 'asc'
  filters.sort = field
  await applyFilters()
}
const exportCsv = async () => {
  if (exporting.value) return
  exporting.value = true
  exportError.value = ''
  try {
    const response = await apiStore.exportAdminLedger(params())
    const csvBlob = new Blob(['\uFEFF', response.data], { type: 'text/csv;charset=utf-8' })
    const blobUrl = URL.createObjectURL(csvBlob)
    const link = document.createElement('a')
    link.href = blobUrl
    link.download = `livro-razao-${filters.date_from || 'inicio'}-${filters.date_to || 'hoje'}.csv`
    document.body.append(link)
    link.click()
    link.remove()
    window.setTimeout(() => URL.revokeObjectURL(blobUrl), 1000)
  } catch (error) {
    exportError.value = error?.response?.data?.message || 'Não foi possível exportar o livro-razão.'
    toast.error(exportError.value)
  } finally {
    exporting.value = false
  }
}
const reconcile = async () => {
  await store.runReconciliation().then(() => { reconciliationTime.value = formatDateTime(new Date()) }).catch(() => {})
}
const showTransaction = async (id) => {
  await store.loadTransaction(id).catch(() => {})
}
const onRouteQuery = async () => {
  const userId = typeof route.query.user_id === 'string' ? route.query.user_id : ''
  if (userId && !filters.user_id) filters.user_id = userId
  await load()
}
onMounted(onRouteQuery)
watch(() => route.query, () => {
  if (!syncingUrl.value) load()
}, { deep: true })
</script>
