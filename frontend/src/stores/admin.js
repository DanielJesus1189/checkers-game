import { defineStore } from 'pinia'
import { ref } from 'vue'

import { useAPIStore } from './api'

const responseData = (response) => response?.data?.data ?? response?.data ?? null
const responseMeta = (response) => response?.data?.meta ?? {}

export const useAdminStore = defineStore('admin', () => {
  const apiStore = useAPIStore()

  const stats = ref(null)
  const statsLoading = ref(false)
  const statsError = ref('')

  const users = ref([])
  const usersMeta = ref({})
  const usersLoading = ref(false)
  const usersError = ref('')
  const user = ref(null)
  const userLoading = ref(false)
  const userError = ref('')

  const settings = ref(null)
  const settingsLoading = ref(false)
  const settingsError = ref('')

  const tournaments = ref([])
  const tournamentsMeta = ref({})
  const tournamentsLoading = ref(false)
  const tournamentsError = ref('')

  const ledger = ref([])
  const ledgerMeta = ref({})
  const ledgerTotals = ref(null)
  const ledgerLoading = ref(false)
  const ledgerError = ref('')
  const reconciliation = ref(null)
  const reconciliationLoading = ref(false)
  const reconciliationError = ref('')
  const transaction = ref(null)
  const transactionLoading = ref(false)
  const transactionError = ref('')

  const logs = ref([])
  const logsMeta = ref({})
  const logsLoading = ref(false)
  const logsError = ref('')
  let adminGeneration = 0

  const loadStats = async (params) => {
    const generation = adminGeneration
    statsLoading.value = true
    statsError.value = ''
    try {
      const next = responseData(await apiStore.getAdminStats(params))
      if (generation === adminGeneration) stats.value = next
      return stats.value
    } catch (error) {
      if (generation === adminGeneration) statsError.value = error?.response?.data?.message || 'Não foi possível carregar as estatísticas.'
      throw error
    } finally {
      if (generation === adminGeneration) statsLoading.value = false
    }
  }

  const loadUsers = async (params) => {
    const generation = adminGeneration
    usersLoading.value = true
    usersError.value = ''
    try {
      const response = await apiStore.getAdminUsers(params)
      if (generation === adminGeneration) {
        users.value = responseData(response) ?? []
        usersMeta.value = responseMeta(response)
      }
      return users.value
    } catch (error) {
      if (generation === adminGeneration) usersError.value = error?.response?.data?.message || 'Não foi possível carregar os utilizadores.'
      throw error
    } finally {
      if (generation === adminGeneration) usersLoading.value = false
    }
  }

  const loadUser = async (id) => {
    const generation = adminGeneration
    user.value = null
    userLoading.value = true
    userError.value = ''
    try {
      const next = responseData(await apiStore.getAdminUser(id))
      if (generation === adminGeneration) user.value = next
      return user.value
    } catch (error) {
      if (generation === adminGeneration) userError.value = error?.response?.data?.message || 'Não foi possível carregar este utilizador.'
      throw error
    } finally {
      if (generation === adminGeneration) userLoading.value = false
    }
  }

  const mutateUser = async (method, ...args) => {
    const response = await apiStore[method](...args)
    return responseData(response)
  }

  const loadSettings = async () => {
    const generation = adminGeneration
    settingsLoading.value = true
    settingsError.value = ''
    try {
      const next = responseData(await apiStore.getAdminSettings())
      if (generation === adminGeneration) settings.value = next
      return settings.value
    } catch (error) {
      if (generation === adminGeneration) settingsError.value = error?.response?.data?.message || 'Não foi possível carregar as definições.'
      throw error
    } finally {
      if (generation === adminGeneration) settingsLoading.value = false
    }
  }

  const saveSettings = async (payload) => {
    await apiStore.updateAdminSettings(payload)
  }

  const loadTournaments = async (params) => {
    const generation = adminGeneration
    tournamentsLoading.value = true
    tournamentsError.value = ''
    try {
      const response = await apiStore.getTournaments(params)
      if (generation === adminGeneration) {
        tournaments.value = responseData(response) ?? []
        tournamentsMeta.value = responseMeta(response)
      }
      return tournaments.value
    } catch (error) {
      if (generation === adminGeneration) tournamentsError.value = error?.response?.data?.message || 'Não foi possível carregar os torneios.'
      throw error
    } finally {
      if (generation === adminGeneration) tournamentsLoading.value = false
    }
  }

  const loadLedger = async (params) => {
    const generation = adminGeneration
    ledgerLoading.value = true
    ledgerError.value = ''
    try {
      const response = await apiStore.getAdminLedger(params)
      if (generation === adminGeneration) {
        ledger.value = response.data.data ?? []
        ledgerMeta.value = response.data.meta ?? {}
        ledgerTotals.value = response.data.totals ?? null
      }
      return ledger.value
    } catch (error) {
      if (generation === adminGeneration) ledgerError.value = error?.response?.data?.message || 'Não foi possível carregar o livro-razão.'
      throw error
    } finally {
      if (generation === adminGeneration) ledgerLoading.value = false
    }
  }

  const runReconciliation = async () => {
    const generation = adminGeneration
    reconciliationLoading.value = true
    reconciliationError.value = ''
    try {
      const next = responseData(await apiStore.getAdminLedgerReconciliation())
      if (generation === adminGeneration) reconciliation.value = next
      return reconciliation.value
    } catch (error) {
      if (generation === adminGeneration) reconciliationError.value = error?.response?.data?.message || 'Não foi possível reconciliar as carteiras.'
      throw error
    } finally {
      if (generation === adminGeneration) reconciliationLoading.value = false
    }
  }

  const loadTransaction = async (id) => {
    const generation = adminGeneration
    transaction.value = null
    transactionLoading.value = true
    transactionError.value = ''
    try {
      const next = responseData(await apiStore.getAdminTransaction(id))
      if (generation === adminGeneration) transaction.value = next
      return transaction.value
    } catch (error) {
      if (generation === adminGeneration) transactionError.value = error?.response?.data?.message || 'Não foi possível carregar esta transação.'
      throw error
    } finally {
      if (generation === adminGeneration) transactionLoading.value = false
    }
  }

  const loadLogs = async (params) => {
    const generation = adminGeneration
    logsLoading.value = true
    logsError.value = ''
    try {
      const response = await apiStore.getAdminLogs(params)
      if (generation === adminGeneration) {
        logs.value = responseData(response) ?? []
        logsMeta.value = responseMeta(response)
      }
      return logs.value
    } catch (error) {
      if (generation === adminGeneration) logsError.value = error?.response?.data?.message || 'Não foi possível carregar o registo de auditoria.'
      throw error
    } finally {
      if (generation === adminGeneration) logsLoading.value = false
    }
  }

  const clearAdminData = () => {
    adminGeneration += 1
    stats.value = null
    statsLoading.value = false
    statsError.value = ''
    users.value = []
    usersLoading.value = false
    usersMeta.value = {}
    usersError.value = ''
    user.value = null
    userLoading.value = false
    userError.value = ''
    settings.value = null
    settingsLoading.value = false
    settingsError.value = ''
    tournaments.value = []
    tournamentsLoading.value = false
    tournamentsMeta.value = {}
    tournamentsError.value = ''
    ledger.value = []
    ledgerLoading.value = false
    ledgerMeta.value = {}
    ledgerTotals.value = null
    ledgerError.value = ''
    reconciliation.value = null
    reconciliationLoading.value = false
    reconciliationError.value = ''
    transaction.value = null
    transactionLoading.value = false
    transactionError.value = ''
    logs.value = []
    logsLoading.value = false
    logsMeta.value = {}
    logsError.value = ''
  }

  return {
    stats, statsLoading, statsError, users, usersMeta, usersLoading, usersError,
    user, userLoading, userError, settings, settingsLoading, settingsError,
    tournaments, tournamentsMeta, tournamentsLoading, tournamentsError,
    ledger, ledgerMeta, ledgerTotals, ledgerLoading, ledgerError,
    reconciliation, reconciliationLoading, reconciliationError, transaction,
    transactionLoading, transactionError, logs, logsMeta, logsLoading, logsError,
    loadStats, loadUsers, loadUser, mutateUser, loadSettings, saveSettings,
    loadTournaments, loadLedger, runReconciliation, loadTransaction, loadLogs,
    clearAdminData,
  }
})
