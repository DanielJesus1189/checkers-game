import { defineStore } from 'pinia'
import { computed, ref } from 'vue'

import { useAPIStore } from './api'

export const useWalletStore = defineStore('wallet', () => {
  const apiStore = useAPIStore()
  const balance = ref(0)
  const exchangeRate = ref(10)
  const feePercent = ref(10)
  const currency = ref({ name: 'Coins', symbol: 'Coins' })
  const transactions = ref([])
  const meta = ref({})
  const loading = ref(false)
  const transactionsLoading = ref(false)
  const error = ref('')
  const transactionsError = ref('')
  const filters = ref({
    type: '',
    status: '',
    from: '',
    to: '',
  })
  const page = ref(1)
  const perPage = ref(15)

  const currentBalance = computed(() => balance.value)

  const loadBalance = async () => {
    loading.value = true
    error.value = ''
    try {
      const response = await apiStore.getWallet()
      const data = response.data.data ?? response.data
      balance.value = Number(data.balance) || 0
      exchangeRate.value = Number(data.exchange_rate) || exchangeRate.value
      feePercent.value = Number(data.fee_percent) || feePercent.value
      currency.value = data.currency || currency.value
    } catch (requestError) {
      error.value = requestError?.response?.data?.message || 'Não foi possível carregar a carteira.'
      throw requestError
    } finally {
      loading.value = false
    }
  }

  const loadTransactions = async (nextPage = page.value) => {
    transactionsLoading.value = true
    transactionsError.value = ''
    try {
      const params = {
        page: nextPage,
        per_page: perPage.value,
        type: filters.value.type || undefined,
        status: filters.value.status || undefined,
        from: filters.value.from || undefined,
        to: filters.value.to || undefined,
      }
      const response = await apiStore.getTransactions(params)
      transactions.value = response.data.data ?? []
      meta.value = response.data.meta ?? {}
      page.value = meta.value.current_page ?? nextPage
    } catch (requestError) {
      transactionsError.value =
        requestError?.response?.data?.message || 'Não foi possível carregar o histórico de transações.'
      throw requestError
    } finally {
      transactionsLoading.value = false
    }
  }

  const refresh = async () => {
    await Promise.all([loadBalance(), loadTransactions()])
  }

  const deposit = async (payload, idempotencyKey) => {
    const response = await apiStore.deposit(payload, idempotencyKey)
    await refresh()
    return response.data
  }

  const withdraw = async (payload, idempotencyKey) => {
    const response = await apiStore.withdraw(payload, idempotencyKey)
    await refresh()
    return response.data
  }

  const clearUserData = () => {
    balance.value = 0
    transactions.value = []
    meta.value = {}
    loading.value = false
    transactionsLoading.value = false
    error.value = ''
    transactionsError.value = ''
    filters.value = { type: '', status: '', from: '', to: '' }
    page.value = 1
  }

  return {
    balance,
    currentBalance,
    exchangeRate,
    feePercent,
    currency,
    transactions,
    meta,
    loading,
    transactionsLoading,
    error,
    transactionsError,
    filters,
    page,
    perPage,
    loadBalance,
    loadTransactions,
    refresh,
    deposit,
    withdraw,
    clearUserData,
  }
})
