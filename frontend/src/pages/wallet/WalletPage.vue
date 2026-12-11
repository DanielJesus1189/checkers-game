<template>
  <section class="space-y-6">
    <PageHeader title="Carteira" description="Consulta o saldo e o histórico de transações.">
      <template #actions>
        <Button type="button" variant="outline" @click="refresh">Atualizar</Button>
      </template>
    </PageHeader>

    <Card>
      <CardHeader>
        <CardTitle>Saldo</CardTitle>
      </CardHeader>
      <CardContent v-if="walletStore.loading" class="h-16 animate-pulse rounded-md bg-muted" />
      <CardContent v-else>
        <p class="text-2xl font-semibold">
          <CurrencyAmount :amount="walletStore.balance" />
        </p>
        <p class="text-sm text-muted-foreground">{{ formatEuro(walletStore.balance / (settingsStore.exchangeRate || 10)) }}</p>
        <p v-if="walletStore.error" class="mt-2 text-sm text-destructive">{{ walletStore.error }}</p>
      </CardContent>
    </Card>

    <Card>
      <CardHeader>
        <CardTitle>Movimentos</CardTitle>
      </CardHeader>
      <CardContent class="space-y-4">
        <p v-if="walletStore.transactionsError" class="text-sm text-destructive">{{ walletStore.transactionsError }}</p>
        <div v-if="walletStore.transactionsLoading" class="h-20 animate-pulse rounded-md bg-muted" />
        <EmptyState v-else-if="walletStore.transactions.length === 0" title="Sem movimentos" description="Ainda não existem transações." />
        <div v-else class="overflow-x-auto">
          <table class="w-full text-left text-sm">
            <thead class="border-b text-muted-foreground">
              <tr>
                <th class="p-2">Data</th>
                <th class="p-2">Tipo</th>
                <th class="p-2">Valor</th>
                <th class="p-2">Estado</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="tx in walletStore.transactions" :key="tx.id" class="border-b">
                <td class="p-2">{{ formatDate(tx.created_at) }}</td>
                <td class="p-2">{{ formatTransactionType(tx.type) }}</td>
                <td class="p-2"><CurrencyAmount :amount="tx.amount" /></td>
                <td class="p-2">{{ formatTransactionStatus(tx.status) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <PaginationControls :current-page="walletStore.meta.current_page ?? walletStore.page" :last-page="walletStore.meta.last_page ?? 1" @change="(p) => walletStore.loadTransactions(p).catch(() => {})" />
      </CardContent>
    </Card>
  </section>
</template>

<script setup>
import { onMounted } from 'vue'

import CurrencyAmount from '@/components/common/CurrencyAmount.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import PaginationControls from '@/components/common/PaginationControls.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { formatDate, formatEuro, formatTransactionStatus, formatTransactionType } from '@/lib/formatters'
import { useSettingsStore } from '@/stores/settings'
import { useWalletStore } from '@/stores/wallet'

const settingsStore = useSettingsStore()
const walletStore = useWalletStore()

const refresh = async () => {
  await walletStore.refresh().catch(() => {})
}

onMounted(() => {
  refresh()
})
</script>
