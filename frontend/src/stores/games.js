import { defineStore } from 'pinia'
import { ref } from 'vue'

import { useAPIStore } from './api'

const responseData = (response) => response?.data?.data ?? response?.data ?? null

export const useGamesStore = defineStore('games', () => {
  const apiStore = useAPIStore()
  const history = ref([])
  const historyMeta = ref({})
  const historyFilters = ref({
    type: '',
    result: '',
    from: '',
    to: '',
    opponent: '',
  })
  const historyPage = ref(1)
  const historyLoading = ref(false)
  const historyError = ref('')
  const publicGames = ref([])
  const publicGamesMeta = ref({})
  const publicGamesLoading = ref(false)
  const publicGamesError = ref('')
  const currentGame = ref(null)
  const gameLoading = ref(false)
  const gameError = ref('')
  let historyRequest = 0
  let gameRequest = 0

  const loadMyGames = async (params = {}) => {
    const request = ++historyRequest
    const filters = { ...historyFilters.value, ...params }
    const page = Number(filters.page ?? historyPage.value) || 1
    const perPage = Number(filters.per_page) || 15
    historyFilters.value = {
      type: filters.type || '',
      result: filters.result || '',
      from: filters.from || '',
      to: filters.to || '',
      opponent: filters.opponent || '',
    }
    historyLoading.value = true
    historyError.value = ''

    try {
      const activeFilters = Object.fromEntries(
        Object.entries(historyFilters.value).filter(([, value]) => value !== ''),
      )
      const response = await apiStore.getMyGames({
        ...activeFilters,
        page,
        per_page: perPage,
      })
      if (request !== historyRequest) return
      history.value = response.data.data ?? []
      historyMeta.value = response.data.meta ?? {}
      historyPage.value = Number(historyMeta.value.current_page) || page
    } catch (error) {
      if (request === historyRequest) {
        historyError.value = error?.response?.data?.message || 'Não foi possível carregar o histórico de jogos.'
      }
      throw error
    } finally {
      if (request === historyRequest) historyLoading.value = false
    }
  }

  const loadPublicGames = async (params = {}) => {
    publicGamesLoading.value = true
    publicGamesError.value = ''
    try {
      const response = await apiStore.getGames(params)
      publicGames.value = response.data.data ?? []
      publicGamesMeta.value = response.data.meta ?? {}
    } catch (error) {
      publicGamesError.value = error?.response?.data?.message || 'Não foi possível carregar os jogos.'
      throw error
    } finally {
      publicGamesLoading.value = false
    }
  }

  const loadGame = async (id) => {
    const request = ++gameRequest
    currentGame.value = null
    gameLoading.value = true
    gameError.value = ''
    try {
      const response = await apiStore.getGame(id)
      if (request !== gameRequest) return
      currentGame.value = responseData(response)
    } catch (error) {
      if (request === gameRequest) {
        gameError.value = error?.response?.data?.message || 'Não foi possível carregar este jogo.'
      }
      throw error
    } finally {
      if (request === gameRequest) gameLoading.value = false
    }
  }

  const clearUserSpecific = () => {
    historyRequest += 1
    gameRequest += 1
    history.value = []
    historyMeta.value = {}
    historyFilters.value = { type: '', result: '', from: '', to: '', opponent: '' }
    historyPage.value = 1
    historyLoading.value = false
    historyError.value = ''
    currentGame.value = null
    gameLoading.value = false
    gameError.value = ''
  }

  return {
    history,
    historyMeta,
    historyFilters,
    historyPage,
    historyLoading,
    historyError,
    publicGames,
    publicGamesMeta,
    publicGamesLoading,
    publicGamesError,
    currentGame,
    gameLoading,
    gameError,
    loadMyGames,
    loadPublicGames,
    loadGame,
    clearUserSpecific,
  }
})
