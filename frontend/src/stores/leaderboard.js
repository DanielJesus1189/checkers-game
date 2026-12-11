import { defineStore } from 'pinia'
import { ref } from 'vue'

import { useAPIStore } from './api'

export const useLeaderboardStore = defineStore('leaderboard', () => {
  const apiStore = useAPIStore()
  const entries = ref([])
  const meta = ref({})
  const page = ref(1)
  const loading = ref(false)
  const error = ref('')
  const topEntries = ref([])
  const topLoading = ref(false)
  const topError = ref('')
  const ownPosition = ref(null)
  const ownPositionLoading = ref(false)
  const ownPositionError = ref('')
  let positionRequest = 0

  const loadPage = async (nextPage = page.value, perPage = 15) => {
    loading.value = true
    error.value = ''
    try {
      const response = await apiStore.getLeaderboard({ page: nextPage, per_page: perPage })
      entries.value = response.data.data ?? []
      meta.value = response.data.meta ?? {}
      page.value = Number(meta.value.current_page) || nextPage
    } catch (requestError) {
      error.value = requestError?.response?.data?.message || 'Não foi possível carregar a classificação.'
      throw requestError
    } finally {
      loading.value = false
    }
  }

  const loadTop = async (limit = 5) => {
    topLoading.value = true
    topError.value = ''
    try {
      const response = await apiStore.getLeaderboard({ page: 1, per_page: limit })
      topEntries.value = response.data.data ?? []
    } catch (requestError) {
      topError.value = requestError?.response?.data?.message || 'Não foi possível carregar o top de jogadores.'
      throw requestError
    } finally {
      topLoading.value = false
    }
  }

  const loadOwnPosition = async (id) => {
    const request = ++positionRequest
    ownPositionLoading.value = true
    ownPositionError.value = ''
    try {
      const response = await apiStore.getPlayer(id)
      if (request !== positionRequest) return
      ownPosition.value = response.data.data ?? response.data
    } catch (requestError) {
      if (request === positionRequest) {
        ownPositionError.value = requestError?.response?.data?.message || 'Não foi possível carregar a sua posição.'
      }
      throw requestError
    } finally {
      if (request === positionRequest) ownPositionLoading.value = false
    }
  }

  const clearUserPosition = () => {
    positionRequest += 1
    ownPosition.value = null
    ownPositionLoading.value = false
    ownPositionError.value = ''
  }

  return {
    entries,
    meta,
    page,
    loading,
    error,
    topEntries,
    topLoading,
    topError,
    ownPosition,
    ownPositionLoading,
    ownPositionError,
    loadPage,
    loadTop,
    loadOwnPosition,
    clearUserPosition,
  }
})
