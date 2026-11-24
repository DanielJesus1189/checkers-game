import { defineStore } from 'pinia'
import axios from 'axios'
import { inject, ref } from 'vue'

export const useAPIStore = defineStore('api', () => {
  const API_BASE_URL = inject('apiBaseURL')
  const token = ref(localStorage.getItem('checkers_auth_token') || undefined)

  if (token.value) {
    axios.defaults.headers.common.Authorization = `Bearer ${token.value}`
  }

  const setToken = (value) => {
    token.value = value
    if (value) {
      localStorage.setItem('checkers_auth_token', value)
      axios.defaults.headers.common.Authorization = `Bearer ${value}`
    } else {
      localStorage.removeItem('checkers_auth_token')
      delete axios.defaults.headers.common.Authorization
    }
  }

  const getGames = () => axios.get(`${API_BASE_URL}/games`)

  const postLogin = async (credentials) => {
    const response = await axios.post(`${API_BASE_URL}/login`, credentials)
    setToken(response.data.token)
    return response.data
  }

  const postLogout = async () => {
    await axios.post(`${API_BASE_URL}/logout`)
    setToken(undefined)
  }

  const getAuthUser = () => axios.get(`${API_BASE_URL}/users/me`)

  return {
    token,
    getGames,
    postLogin,
    postLogout,
    getAuthUser,
  }
})
