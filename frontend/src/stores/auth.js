import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import { useAPIStore } from './api'
import { useSocketStore } from './socket'

export const useAuthStore = defineStore('auth', () => {
  const apiStore = useAPIStore()
  const socketStore = useSocketStore()
  const currentUser = ref(undefined)
  const isLoggedIn = computed(() => currentUser.value !== undefined)
  const currentUserID = computed(() => currentUser.value?.id)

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
      return false
    }
  }

  const login = async (credentials) => {
    await apiStore.postLogin(credentials)
    await loadCurrentUser()
    return currentUser.value
  }

  const logout = async () => {
    socketStore.emitLeave()
    await apiStore.postLogout()
    currentUser.value = undefined
  }

  return {
    currentUser,
    isLoggedIn,
    currentUserID,
    reloadLocalToken,
    loadCurrentUser,
    login,
    logout,
  }
})
