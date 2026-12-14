import { defineStore } from 'pinia'
import { ref } from 'vue'

import { useAPIStore } from './api'

export const useSettingsStore = defineStore('settings', () => {
  const apiStore = useAPIStore()
  const currencyName = ref('Coins')
  const currencySymbol = ref('Coins')
  const exchangeRate = ref(10)
  const feePercent = ref(10)
  const rankedEntryFee = ref(10)
  const loading = ref(false)
  const loaded = ref(false)

  const applyPublicSettings = async () => {
    const response = await apiStore.getPublicSettings()
    const data = response.data.data ?? response.data
    currencyName.value = data?.currency?.name || currencyName.value
    currencySymbol.value = data?.currency?.symbol || currencySymbol.value
    exchangeRate.value = Number(data?.exchange_rate) || exchangeRate.value
    feePercent.value = Number(data?.fee_percent) || feePercent.value
    rankedEntryFee.value = Number(data?.ranked_entry_fee) || rankedEntryFee.value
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
