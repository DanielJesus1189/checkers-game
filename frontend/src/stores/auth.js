import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { useAPIStore } from './api'

const USER_STORAGE_KEY = 'checkers_auth_user'

export const useAuthStore = defineStore('auth', () => {
  const apiStore = useAPIStore()
  const storedUser = localStorage.getItem(USER_STORAGE_KEY)
  const currentUser = ref(storedUser ? JSON.parse(storedUser) : undefined)
  const isLoggedIn = computed(() => currentUser.value !== undefined)

  const persistUser = (user) => {
    currentUser.value = user
    if (user) {
      localStorage.setItem(USER_STORAGE_KEY, JSON.stringify(user))
    } else {
      localStorage.removeItem(USER_STORAGE_KEY)
    }
  }

  const restoreSession = async () => {
    if (!apiStore.token) return false

    try {
      const response = await apiStore.getAuthUser()
      persistUser(response.data.data ?? response.data)
      return true
    } catch {
      persistUser(undefined)
      apiStore.postLogout().catch(() => {})
      return false
    }
  }

  const login = async (credentials) => {
    await apiStore.postLogin(credentials)
    const response = await apiStore.getAuthUser()
    const user = response.data.data ?? response.data
    persistUser(user)
    return user
  }

  const logout = async () => {
    await apiStore.postLogout()
    persistUser(undefined)
  }

  return {
    currentUser,
    isLoggedIn,
    restoreSession,
    login,
    logout,
  }
})
