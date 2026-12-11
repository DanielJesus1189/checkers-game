import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import { useAPIStore } from './api'
import { useSocketStore } from './socket'
import { useGamesStore } from './games'
import { useLeaderboardStore } from './leaderboard'
import { useTournamentsStore } from './tournaments'
import { useWalletStore } from './wallet'
import { useAdminStore } from './admin'

export const useAuthStore = defineStore('auth', () => {
  const apiStore = useAPIStore()
  const socketStore = useSocketStore()
  const gamesStore = useGamesStore()
  const leaderboardStore = useLeaderboardStore()
  const tournamentsStore = useTournamentsStore()
  const walletStore = useWalletStore()
  const adminStore = useAdminStore()
  const currentUser = ref(undefined)
  const isLoggedIn = computed(() => currentUser.value !== undefined)
  const isAdmin = computed(() => currentUser.value?.role === 'A')
  const currentUserID = computed(() => currentUser.value?.id)

  const clearUserData = () => {
    gamesStore.clearUserSpecific()
    leaderboardStore.clearUserPosition()
    tournamentsStore.clearUserData()
    walletStore.clearUserData()
    adminStore.clearAdminData()
  }

  const reloadLocalToken = () => {
    apiStore.token = localStorage.getItem('token') || undefined
    if (apiStore.token) {
      apiStore.setAuthenticationHeader(apiStore.token)
    } else {
      apiStore.resetAuthenticationHeader()
    }
  }

  const loadCurrentUser = async () => {
    if (!apiStore.token) {
      currentUser.value = undefined
      clearUserData()
      return false
    }
    try {
      const response = await apiStore.getAuthUser()
      currentUser.value = response.data.data ?? response.data
      socketStore.emitJoin(apiStore.token)
      return true
    } catch {
      currentUser.value = undefined
      apiStore.resetAuthenticationHeader()
      socketStore.emitLeave()
      clearUserData()
      return false
    }
  }

  const login = async (credentials) => {
    await apiStore.postLogin(credentials)
    await loadCurrentUser()
    return currentUser.value
  }

  const register = async (payload) => {
    await apiStore.postRegister(payload)
    await loadCurrentUser()
    return currentUser.value
  }

  const logout = async () => {
    socketStore.emitLeave()
    try {
      await apiStore.postLogout()
    } finally {
      apiStore.resetAuthenticationHeader()
      currentUser.value = undefined
      clearUserData()
    }
  }

  return {
    currentUser,
    isLoggedIn,
    isAdmin,
    currentUserID,
    reloadLocalToken,
    loadCurrentUser,
    login,
    register,
    logout,
  }
})
