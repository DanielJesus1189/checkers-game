import { defineStore } from 'pinia'
import { ref } from 'vue'

import { useAPIStore } from './api'

export const useSettingsStore = defineStore('settings', () => {
  const apiStore = useAPIStore()
  const currencyName = ref('')
  const currencySymbol = ref('')
  const exchangeRate = ref(10)
  const feePercent = ref(10)
  const rankedEntryFee = ref(5)
  const loading = ref(false)
  const loaded = ref(false)

  const applyPublicSettings = async () => {
    const response = await apiStore.getPublicSettings()
    const data = response.data.data ?? response.data
    if (typeof data?.currency?.name === 'string') currencyName.value = data.currency.name
    if (typeof data?.currency?.symbol === 'string') currencySymbol.value = data.currency.symbol
    const exchangeRateValue = Number(data?.exchange_rate)
    const feePercentValue = Number(data?.fee_percent)
    const rankedEntryFeeValue = Number(data?.ranked_entry_fee)
    if (Number.isInteger(exchangeRateValue) && exchangeRateValue > 0) exchangeRate.value = exchangeRateValue
    if (Number.isInteger(feePercentValue) && feePercentValue >= 0 && feePercentValue < 100) feePercent.value = feePercentValue
    if (Number.isInteger(rankedEntryFeeValue) && rankedEntryFeeValue >= 0) rankedEntryFee.value = rankedEntryFeeValue
    loaded.value = true
  }

  const load = async () => {
    if (loaded.value || loading.value) return
    loading.value = true
    try {
      await applyPublicSettings()
    } catch {
      // Keep the safe fallbacks when public settings are temporarily unavailable.
    } finally {
      loading.value = false
    }
  }

  const refresh = async () => {
    loading.value = true
    try {
      await applyPublicSettings()
    } finally {
      loading.value = false
    }
  }

  return {
    currencyName,
    currencySymbol,
    exchangeRate,
    feePercent,
    rankedEntryFee,
    loading,
    loaded,
    load,
    refresh,
  }
})
