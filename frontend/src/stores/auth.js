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

  const TAB_ID = Math.random().toString(36).slice(2)
  let authChannel = null
  const ensureAuthChannel = () => {
    if (authChannel || typeof BroadcastChannel === 'undefined') return authChannel
    authChannel = new BroadcastChannel('checkers-auth')
    authChannel.onmessage = (e) => {
      const msg = e.data || {}
      if (msg.type === 'ping' && msg.tabId !== TAB_ID && isLoggedIn.value) {
        authChannel.postMessage({ type: 'pong', tabId: TAB_ID })
      }
    }
    return authChannel
  }

  const hasOtherLoggedInTab = async () => {
    const channel = ensureAuthChannel()
    if (!channel) return false
    return await new Promise((resolve) => {
      let done = false
      const finish = (value) => {
        if (done) return
        done = true
        clearTimeout(timer)
        channel.removeEventListener('message', onMessage)
        resolve(value)
      }
      const onMessage = (e) => {
        const msg = e.data || {}
        if (msg.type === 'pong' && msg.tabId !== TAB_ID) finish(true)
      }
      const timer = setTimeout(() => finish(false), 250)
      channel.addEventListener('message', onMessage)
      channel.postMessage({ type: 'ping', tabId: TAB_ID })
    })
  }

  ensureAuthChannel()

  const clearUserData = () => {
    gamesStore.clearUserSpecific()
    leaderboardStore.clearUserPosition()
    tournamentsStore.clearUserData()
    walletStore.clearUserData()
    adminStore.clearAdminData()
  }

  const reloadLocalToken = () => {
    apiStore.token = sessionStorage.getItem('token') || undefined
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
    if (await hasOtherLoggedInTab()) {
      throw new Error('Não pode abrir duas contas no mesmo browser.')
    }
    await apiStore.postLogin(credentials)
    await loadCurrentUser()
    return currentUser.value
  }

  const register = async (payload) => {
    if (await hasOtherLoggedInTab()) {
      throw new Error('Não pode abrir duas contas no mesmo browser.')
    }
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
