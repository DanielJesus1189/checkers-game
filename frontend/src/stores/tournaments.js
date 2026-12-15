import { defineStore } from 'pinia'
import { ref } from 'vue'

import { useAPIStore } from './api'
import { useWalletStore } from './wallet'

const getData = (response) => response?.data?.data ?? response?.data

export const useTournamentsStore = defineStore('tournaments', () => {
  const apiStore = useAPIStore()
  const walletStore = useWalletStore()
  const items = ref([])
  const meta = ref({})
  const page = ref(1)
  const status = ref('')
  const loading = ref(false)
  const error = ref('')
  const detail = ref(null)
  const detailLoading = ref(false)
  const detailError = ref('')
  const myItems = ref([])
  const myMeta = ref({})
  const myPage = ref(1)
  const myLoading = ref(false)
  const myError = ref('')
  const myDetails = ref({})
  const myDetailsLoading = ref(false)
  const myDetailsError = ref('')
  let myItemsRequest = 0
  let myDetailsRequest = 0

  const loadList = async ({ nextPage = page.value, nextStatus = status.value } = {}) => {
    loading.value = true
    error.value = ''
    status.value = nextStatus || ''
    try {
      const response = await apiStore.getTournaments({
        page: nextPage,
        status: status.value || undefined,
      })
      items.value = response.data.data ?? []
      meta.value = response.data.meta ?? {}
      page.value = Number(meta.value.current_page) || nextPage
    } catch (requestError) {
      error.value = requestError?.response?.data?.message || 'Não foi possível carregar os torneios.'
      throw requestError
    } finally {
      loading.value = false
    }
  }

  const loadDetail = async (id) => {
    detail.value = null
    detailLoading.value = true
    detailError.value = ''
    try {
      const response = await apiStore.getTournament(id)
      detail.value = getData(response)
      return detail.value
    } catch (requestError) {
      detailError.value = requestError?.response?.data?.message || 'Não foi possível carregar este torneio.'
      throw requestError
    } finally {
      detailLoading.value = false
    }
  }

  const refreshDetail = async (id) => {
    detailError.value = ''
    try {
      const response = await apiStore.getTournament(id)
      detail.value = getData(response)
      return detail.value
    } catch (requestError) {
      detailError.value = requestError?.response?.data?.message || 'Não foi possível atualizar este torneio.'
      throw requestError
    }
  }

  const loadMyTournaments = async (nextPage = myPage.value) => {
    const request = ++myItemsRequest
    myLoading.value = true
    myError.value = ''
    try {
      const response = await apiStore.getMyTournaments({ page: nextPage })
      if (request !== myItemsRequest) return
      myItems.value = response.data.data ?? []
      myMeta.value = response.data.meta ?? {}
      myPage.value = Number(myMeta.value.current_page) || nextPage
    } catch (requestError) {
      if (request === myItemsRequest) {
        myError.value = requestError?.response?.data?.message || 'Não foi possível carregar os seus torneios.'
      }
      throw requestError
    } finally {
      if (request === myItemsRequest) myLoading.value = false
    }
  }

  const loadMyTournamentDetails = async () => {
    const request = ++myDetailsRequest
    myDetailsLoading.value = true
    myDetailsError.value = ''
    try {
      const details = await Promise.all(
        myItems.value.map(async (item) => {
          const response = await apiStore.getTournament(item.id)
          return [item.id, getData(response)]
        }),
      )
      if (request !== myDetailsRequest) return
      myDetails.value = Object.fromEntries(details)
    } catch (requestError) {
      if (request === myDetailsRequest) {
        myDetailsError.value = requestError?.response?.data?.message || 'Não foi possível carregar o progresso dos torneios.'
      }
      throw requestError
    } finally {
      if (request === myDetailsRequest) myDetailsLoading.value = false
    }
  }

  const join = async (id) => {
    await apiStore.joinTournament(id)
    await Promise.all([walletStore.loadBalance(), loadDetail(id)])
    return detail.value
  }

  const leave = async (id) => {
    await apiStore.leaveTournament(id)
    await Promise.all([walletStore.loadBalance(), loadDetail(id)])
    return detail.value
  }

  const clearUserData = () => {
    myItemsRequest += 1
    myDetailsRequest += 1
    myItems.value = []
    myMeta.value = {}
    myPage.value = 1
    myLoading.value = false
    myError.value = ''
    myDetails.value = {}
    myDetailsLoading.value = false
    myDetailsError.value = ''
  }

  return {
    items,
    meta,
    page,
    status,
    loading,
    error,
    detail,
    detailLoading,
    detailError,
    myItems,
    myMeta,
    myPage,
    myLoading,
    myError,
    myDetails,
    myDetailsLoading,
    myDetailsError,
    loadList,
    loadDetail,
    refreshDetail,
    loadMyTournaments,
    loadMyTournamentDetails,
    join,
    leave,
    clearUserData,
  }
})
