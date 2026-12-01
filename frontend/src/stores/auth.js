import { computed, inject, ref } from 'vue'
import { defineStore } from 'pinia'
import { useAPIStore } from './api'

export const useAuthStore = defineStore('auth', () => {
  const apiStore = useAPIStore()
  const socket = inject('socket')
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
      socket.auth = { token: apiStore.token }
      if (socket.connected) {
        socket.emit('join', { token: apiStore.token })
      }
      return true
    } catch {
      currentUser.value = undefined
      apiStore.resetAuthenticationHeader()
      return false
    }
  }

  const login = async (credentials) => {
    await apiStore.postLogin(credentials)
    await loadCurrentUser()
    return currentUser.value
  }

  const logout = async () => {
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
