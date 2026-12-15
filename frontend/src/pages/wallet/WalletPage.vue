<template>
  <section class="space-y-6">
    <PageHeader title="Carteira" description="Consulta o saldo, deposita e levanta fundos." />

    <Card>
      <CardHeader><CardTitle>Saldo</CardTitle></CardHeader>
      <CardContent v-if="walletStore.loading" class="h-16 animate-pulse rounded-md bg-muted" />
      <CardContent v-else>
        <p class="text-2xl font-semibold"><CurrencyAmount :amount="walletStore.balance" /></p>
        <p class="text-sm text-muted-foreground">Equivalente a {{ formatEuro(walletStore.balance / (settingsStore.exchangeRate || 10)) }}</p>
        <p v-if="walletStore.error" role="alert" class="mt-2 text-sm text-destructive">{{ walletStore.error }}</p>
      </CardContent>
    </Card>

    <p v-if="operationError" role="alert" class="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive">
      {{ operationError }}
    </p>
    <p v-if="operationNotice" role="status" class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950">
      {{ operationNotice }}
      <Button v-if="pendingKind" type="button" variant="link" class="ml-2 h-auto p-0" @click="showPendingTransactions">Ver transação pendente</Button>
    </p>

    <div class="grid gap-6 lg:grid-cols-2">
      <Card>
        <CardHeader>
          <CardTitle>Depositar</CardTitle>
          <CardDescription>Indica o método de pagamento e o valor em euros.</CardDescription>
        </CardHeader>
        <CardContent>
          <form class="space-y-4" @submit.prevent="prepareOperation('deposit')">
            <div class="space-y-1">
              <Label for="deposit-type">Método de pagamento</Label>
              <select id="deposit-type" v-model="forms.deposit.type" class="h-9 w-full rounded-md border bg-background px-3 text-sm" :disabled="operationLoading">
                <option v-for="type in paymentTypes" :key="type" :value="type">{{ paymentTypeLabels[type] }}</option>
              </select>
              <p v-if="fieldErrors.deposit.type" class="text-xs text-destructive">{{ fieldErrors.deposit.type }}</p>
            </div>
            <div class="space-y-1">
              <Label for="deposit-reference">{{ paymentReferenceLabels[forms.deposit.type] }}</Label>
              <Input
                id="deposit-reference"
                v-model.trim="forms.deposit.reference"
                :placeholder="paymentReferencePlaceholders[forms.deposit.type]"
                autocomplete="off"
                :disabled="operationLoading"
              />
              <p class="text-xs text-muted-foreground">{{ paymentRules[forms.deposit.type].hint }}</p>
              <p v-if="fieldErrors.deposit.reference" class="text-xs text-destructive">{{ fieldErrors.deposit.reference }}</p>
            </div>
            <div class="space-y-1">
              <Label for="deposit-value">Valor em euros</Label>
              <Input id="deposit-value" v-model.number="forms.deposit.value" type="number" min="1" max="99" step="1" inputmode="numeric" :disabled="operationLoading" />
              <p v-if="fieldErrors.deposit.value" class="text-xs text-destructive">{{ fieldErrors.deposit.value }}</p>
            </div>
            <div v-if="depositPreview" class="rounded-md bg-muted/50 p-3 text-sm">
              <p>Valor bruto: {{ formatEuro(forms.deposit.value) }}</p>
              <p>Comissão: <CurrencyAmount :amount="depositPreview.fee" /></p>
              <p class="font-medium">A receber: <CurrencyAmount :amount="depositPreview.net" /></p>
            </div>
            <Button type="submit" class="w-full" :disabled="operationLoading">
              {{ operationLoading && activeConfirmation?.kind === 'deposit' ? 'A processar…' : 'Continuar com o depósito' }}
            </Button>
          </form>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>Levantar</CardTitle>
          <CardDescription>Indica o método de pagamento e o valor em euros a receber.</CardDescription>
        </CardHeader>
        <CardContent>
          <form class="space-y-4" @submit.prevent="prepareOperation('withdraw')">
            <div class="space-y-1">
              <Label for="withdraw-type">Método de pagamento</Label>
              <select id="withdraw-type" v-model="forms.withdraw.type" class="h-9 w-full rounded-md border bg-background px-3 text-sm" :disabled="operationLoading">
                <option v-for="type in paymentTypes" :key="type" :value="type">{{ paymentTypeLabels[type] }}</option>
              </select>
              <p v-if="fieldErrors.withdraw.type" class="text-xs text-destructive">{{ fieldErrors.withdraw.type }}</p>
            </div>
            <div class="space-y-1">
              <Label for="withdraw-reference">{{ paymentReferenceLabels[forms.withdraw.type] }}</Label>
              <Input
                id="withdraw-reference"
                v-model.trim="forms.withdraw.reference"
                :placeholder="paymentReferencePlaceholders[forms.withdraw.type]"
                autocomplete="off"
                :disabled="operationLoading"
              />
              <p class="text-xs text-muted-foreground">{{ paymentRules[forms.withdraw.type].hint }}</p>
              <p v-if="fieldErrors.withdraw.reference" class="text-xs text-destructive">{{ fieldErrors.withdraw.reference }}</p>
            </div>
            <div class="space-y-1">
              <Label for="withdraw-value">Valor em euros a receber</Label>
              <Input id="withdraw-value" v-model.number="forms.withdraw.value" type="number" min="1" max="99" step="1" inputmode="numeric" :disabled="operationLoading" />
              <p v-if="fieldErrors.withdraw.value" class="text-xs text-destructive">{{ fieldErrors.withdraw.value }}</p>
            </div>
            <div v-if="withdrawPreview" class="rounded-md bg-muted/50 p-3 text-sm">
              <p>Valor bruto (equivalente): <CurrencyAmount :amount="withdrawPreview.gross" /></p>
              <p>Comissão: <CurrencyAmount :amount="withdrawPreview.fee" /></p>
              <p class="font-medium">Débito da carteira: <CurrencyAmount :amount="withdrawPreview.debit" /></p>
            </div>
            <Button type="submit" class="w-full" :disabled="operationLoading">
              {{ operationLoading && activeConfirmation?.kind === 'withdraw' ? 'A processar…' : 'Continuar com o levantamento' }}
            </Button>
          </form>
        </CardContent>
      </Card>
    </div>

    <Card>
      <CardHeader><CardTitle>Histórico de movimentos</CardTitle></CardHeader>
      <CardContent class="space-y-4">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
          <label class="grid gap-1 text-sm">Tipo
            <select v-model="walletStore.filters.type" class="h-9 rounded-md border bg-background px-3">
              <option value="">Todos</option>
              <option v-for="(label, type) in transactionTypeLabels" :key="type" :value="type">{{ label }}</option>
            </select>
          </label>
          <label class="grid gap-1 text-sm">Estado
            <select v-model="walletStore.filters.status" class="h-9 rounded-md border bg-background px-3">
              <option value="">Todos</option>
              <option v-for="(label, status) in transactionStatusLabels" :key="status" :value="status">{{ label }}</option>
            </select>
          </label>
          <label class="grid gap-1 text-sm">Data inicial<Input v-model="walletStore.filters.from" type="date" /></label>
          <label class="grid gap-1 text-sm">Data final<Input v-model="walletStore.filters.to" type="date" /></label>
          <div class="flex items-end gap-2">
            <Button type="button" :disabled="walletStore.transactionsLoading" @click="applyFilters">Filtrar</Button>
            <Button type="button" variant="outline" :disabled="walletStore.transactionsLoading" @click="clearFilters">Limpar</Button>
          </div>
        </div>

        <p v-if="walletStore.transactionsError" role="alert" class="text-sm text-destructive">
          {{ walletStore.transactionsError }}
          <Button type="button" variant="link" class="h-auto p-0" @click="loadTransactions">Tentar novamente</Button>
        </p>
        <LoadingSkeleton v-else-if="walletStore.transactionsLoading" :rows="4" />
        <EmptyState v-else-if="walletStore.transactions.length === 0" title="Sem movimentos" description="Ainda não existem transações para estes filtros." />
        <template v-else>
          <div class="hidden overflow-x-auto rounded-md border md:block">
            <table class="w-full min-w-[64rem] text-left text-sm">
              <thead class="border-b bg-muted/40 text-muted-foreground">
                <tr><th class="p-2">Data</th><th class="p-2">Tipo</th><th class="p-2">Montante</th><th class="p-2">Comissão</th><th class="p-2">Valor em euros</th><th class="p-2">Método / referência</th><th class="p-2">Estado</th><th class="p-2">Saldo após</th></tr>
              </thead>
              <tbody>
                <tr v-for="transaction in walletStore.transactions" :key="transaction.id" class="border-b last:border-0">
                  <td class="p-2">{{ formatDateTime(transaction.created_at) }}</td>
                  <td class="p-2">{{ transactionTypeLabels[transaction.type] ?? transaction.type }}</td>
                  <td class="p-2"><CurrencyAmount :amount="transaction.amount" /></td>
                  <td class="p-2"><CurrencyAmount :amount="transaction.fee" /></td>
                  <td class="p-2">{{ transaction.euro_value === null ? '—' : formatEuro(transaction.euro_value) }}</td>
                  <td class="p-2">{{ paymentDetails(transaction) }}</td>
                  <td class="p-2">{{ transactionStatusLabels[transaction.status] ?? transaction.status }}</td>
                  <td class="p-2"><CurrencyAmount :amount="transaction.balance_after" /></td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="grid gap-3 md:hidden">
            <article v-for="transaction in walletStore.transactions" :key="transaction.id" class="space-y-2 rounded-md border p-3 text-sm">
              <div class="flex justify-between gap-2"><strong>{{ transactionTypeLabels[transaction.type] ?? transaction.type }}</strong><span>{{ formatDateTime(transaction.created_at) }}</span></div>
              <p>Montante: <CurrencyAmount :amount="transaction.amount" /> · Comissão: <CurrencyAmount :amount="transaction.fee" /></p>
              <p>Valor em euros: {{ transaction.euro_value === null ? '—' : formatEuro(transaction.euro_value) }}</p>
              <p>{{ paymentDetails(transaction) }} · {{ transactionStatusLabels[transaction.status] ?? transaction.status }}</p>
              <p v-if="transaction.failure_reason" class="text-destructive">{{ transaction.failure_reason }}</p>
              <p>Saldo após: <CurrencyAmount :amount="transaction.balance_after" /></p>
            </article>
          </div>
          <PaginationControls
            :current-page="Number(walletStore.meta.current_page ?? walletStore.page)"
            :last-page="Number(walletStore.meta.last_page ?? 1)"
            @change="loadTransactions"
          />
        </template>
      </CardContent>
    </Card>

    <ConfirmDialog
      :open="Boolean(activeConfirmation)"
      :title="activeConfirmation?.kind === 'deposit' ? 'Confirmar depósito' : 'Confirmar levantamento'"
      :description="confirmationDescription"
      :confirm-label="activeConfirmation?.kind === 'deposit' ? 'Confirmar depósito' : 'Confirmar levantamento'"
      :loading="operationLoading"
      @cancel="activeConfirmation = null"
      @confirm="submitOperation"
    />
  </section>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { toast } from 'vue-sonner'

import ConfirmDialog from '@/components/common/ConfirmDialog.vue'
import CurrencyAmount from '@/components/common/CurrencyAmount.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import PaginationControls from '@/components/common/PaginationControls.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { useCurrencyFormat } from '@/composables/useCurrencyFormat'
import { getErrorMessage, getFieldErrors } from '@/lib/api-errors'
import { formatDateTime } from '@/lib/formatters'
import {
  paymentReferenceLabels,
  paymentReferencePlaceholders,
  paymentTypeLabels,
  transactionStatusLabels,
  transactionTypeLabels,
} from '@/lib/labels'
import { paymentRules, paymentTypes, validatePaymentReference, validatePaymentValue } from '@/lib/payment'
import { useSettingsStore } from '@/stores/settings'
import { useWalletStore } from '@/stores/wallet'

const walletStore = useWalletStore()
const settingsStore = useSettingsStore()
const { formatEuro, formatCoins } = useCurrencyFormat()

const forms = reactive({
  deposit: { type: paymentTypes[0], reference: '', value: 10 },
  withdraw: { type: paymentTypes[0], reference: '', value: 9 },
})
const fieldErrors = reactive({ deposit: {}, withdraw: {} })
const attemptKeys = reactive({ deposit: null, withdraw: null })
const activeConfirmation = ref(null)
const operationLoading = ref(false)
const operationError = ref('')
const operationNotice = ref('')
const pendingKind = ref('')

const calculateDeposit = (value) => {
  if (!validatePaymentValue(value)) return null
  const gross = BigInt(value) * BigInt(settingsStore.exchangeRate)
  const feePercent = BigInt(settingsStore.feePercent)
  const credit = gross * (100n - feePercent) / 100n
  return { gross: String(gross), fee: String(gross - credit), net: String(credit) }
}

const calculateWithdrawal = (value) => {
  if (!validatePaymentValue(value)) return null
  const gross = BigInt(value) * BigInt(settingsStore.exchangeRate)
  const divisor = 100n - BigInt(settingsStore.feePercent)
  const debit = (gross * 100n + divisor - 1n) / divisor
  return { gross: String(gross), fee: String(debit - gross), debit: String(debit) }
}

const depositPreview = computed(() => calculateDeposit(forms.deposit.value))
const withdrawPreview = computed(() => calculateWithdrawal(forms.withdraw.value))
const confirmationDescription = computed(() => {
  const current = activeConfirmation.value
  if (!current) return ''
  const preview = current.kind === 'deposit'
    ? calculateDeposit(current.payload.value)
    : calculateWithdrawal(current.payload.value)
  if (current.kind === 'deposit') {
    return `Serão enviados ${formatEuro(current.payload.value)} ao gateway. A carteira receberá ${formatCoins(preview.net)} após a comissão de ${formatCoins(preview.fee)}.`
  }
  return `Serão enviados ${formatEuro(current.payload.value)} ao gateway. A carteira será debitada em ${formatCoins(preview.debit)}, incluindo ${formatCoins(preview.fee)} de comissão.`
})

const clearFieldErrors = (kind) => {
  for (const key of Object.keys(fieldErrors[kind])) delete fieldErrors[kind][key]
}

const validateForm = (kind) => {
  clearFieldErrors(kind)
  const form = forms[kind]
  if (!paymentTypes.includes(form.type)) fieldErrors[kind].type = 'Seleciona um método de pagamento válido.'
  if (!String(form.reference ?? '').trim()) {
    fieldErrors[kind].reference = 'A referência é obrigatória.'
  } else if (!validatePaymentReference(form.type, form.reference)) {
    fieldErrors[kind].reference = `A referência tem de respeitar o formato: ${paymentRules[form.type].hint}.`
  }
  if (!validatePaymentValue(form.value)) fieldErrors[kind].value = 'Indica um valor inteiro entre 1 e 99 euros.'
  if (kind === 'deposit' && calculateDeposit(form.value)?.net === '0') {
    fieldErrors[kind].value = 'As definições atuais não permitem creditar um montante positivo para este depósito.'
  }
  return Object.keys(fieldErrors[kind]).length === 0
}

const prepareOperation = (kind) => {
  operationError.value = ''
  operationNotice.value = ''
  pendingKind.value = ''
  if (!validateForm(kind)) return
  activeConfirmation.value = {
    kind,
    payload: {
      type: forms[kind].type,
      reference: String(forms[kind].reference).trim(),
      value: Number(forms[kind].value),
    },
  }
}

const idempotencyKeyFor = (kind, payload) => {
  const fingerprint = JSON.stringify(payload)
  if (!attemptKeys[kind] || attemptKeys[kind].fingerprint !== fingerprint) {
    if (!globalThis.crypto?.randomUUID) throw new Error('Este navegador não consegue gerar uma chave de idempotência segura.')
    attemptKeys[kind] = { fingerprint, key: globalThis.crypto.randomUUID() }
  }
  return attemptKeys[kind].key
}

const resetForm = (kind) => {
  forms[kind].reference = ''
  forms[kind].value = kind === 'deposit' ? 10 : 9
}

const submitOperation = async () => {
  const current = activeConfirmation.value
  if (!current || operationLoading.value) return
  operationLoading.value = true
  operationError.value = ''
  operationNotice.value = ''
  clearFieldErrors(current.kind)

  try {
    const key = idempotencyKeyFor(current.kind, current.payload)
    const result = current.kind === 'deposit'
      ? await walletStore.deposit(current.payload, key)
      : await walletStore.withdraw(current.payload, key)
    const transaction = result?.data ?? result
    activeConfirmation.value = null

    if (transaction?.status === 'completed') {
      attemptKeys[current.kind] = null
      resetForm(current.kind)
      toast.success(current.kind === 'deposit' ? 'Depósito concluído.' : 'Levantamento concluído.')
    } else if (transaction?.status === 'pending') {
      pendingKind.value = current.kind
      operationNotice.value = `A transação #${transaction.id} continua pendente. Não repitas o pagamento com uma chave nova; a reconciliação tem de confirmar o resultado no gateway.`
    } else {
      attemptKeys[current.kind] = null
      operationError.value = transaction?.failure_reason || 'A transação não foi concluída. Consulta o histórico antes de iniciar outra tentativa.'
    }
  } catch (error) {
    const code = error?.response?.data?.error_code
    const status = Number(error?.response?.status)
    const isAmbiguous = code === 'payment_outcome_unknown' || !error?.response || (status >= 500 && code !== 'gateway_unavailable')
    if (!isAmbiguous) attemptKeys[current.kind] = null
    fieldErrors[current.kind] = getFieldErrors(error)
    operationError.value = Object.values(fieldErrors[current.kind])[0]
      || getErrorMessage(error, 'Não foi possível concluir a operação.')
    if (code === 'payment_outcome_unknown' && error?.response?.data?.transaction_id) {
      pendingKind.value = current.kind
      operationNotice.value = `A transação #${error.response.data.transaction_id} ficou pendente. Não cries uma nova tentativa até o resultado ser reconciliado.`
    }
    await walletStore.refresh().catch(() => {})
    activeConfirmation.value = null
    toast.error(operationError.value)
  } finally {
    operationLoading.value = false
  }
}

const paymentDetails = (transaction) => {
  const parts = []
  if (transaction.payment_type) parts.push(paymentTypeLabels[transaction.payment_type] ?? transaction.payment_type)
  if (transaction.payment_reference) parts.push(maskReference(transaction.payment_reference))
  return parts.join(' · ') || '—'
}

const maskReference = (value) => {
  if (!value) return '—'
  const reference = String(value)
  if (reference.length <= 4) return '••••'
  const visible = Math.min(4, reference.length)
  return `${'•'.repeat(reference.length - visible)}${reference.slice(-visible)}`
}

const loadTransactions = async (page = walletStore.page) => {
  await walletStore.loadTransactions(page).catch(() => {})
}

const applyFilters = async () => {
  await loadTransactions(1)
}

const clearFilters = async () => {
  walletStore.filters = { type: '', status: '', from: '', to: '' }
  await loadTransactions(1)
}

const showPendingTransactions = async () => {
  walletStore.filters.type = pendingKind.value === 'withdraw' ? 'withdrawal' : 'deposit'
  walletStore.filters.status = 'pending'
  walletStore.filters.from = ''
  walletStore.filters.to = ''
  await loadTransactions(1)
}

const refresh = async () => {
  await walletStore.refresh().catch(() => {})
}

onMounted(async () => {
  await settingsStore.load()
  await refresh()
})
</script>
