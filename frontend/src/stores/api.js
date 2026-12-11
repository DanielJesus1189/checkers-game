import { defineStore } from 'pinia'
import axios from 'axios'
import { inject, ref } from 'vue'
import { toast } from 'vue-sonner'

export const useAPIStore = defineStore('api', () => {
  const appSettings = inject('appSettings')
  axios.defaults.baseURL = appSettings.apiBaseUrl

  const token = ref(localStorage.getItem('token') || undefined)
  if (token.value) {
    setAuthenticationHeader(token.value)
  }

  function setAuthenticationHeader(value) {
    token.value = value
    localStorage.setItem('token', value)
    axios.defaults.headers.common.Authorization = `Bearer ${value}`
  }

  function resetAuthenticationHeader() {
    token.value = undefined
    localStorage.removeItem('token')
    delete axios.defaults.headers.common.Authorization
  }

  // Auth / profile
  const getMetadata = () => axios.get('/metadata')
  const getAuthUser = () => axios.get('/users/me')
  const putUser = (user) => axios.put(`/users/${user.id}`, user)
  const patchUserPhoto = (id, photo_url) => axios.patch(`/users/${id}/photo-url`, { photo_url })
  const uploadProfilePhoto = async (file) => {
    const formData = new FormData()
    formData.append('photo', file)
    const uploadPromise = axios.post('/files/userphoto', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    })
    toast.promise(uploadPromise, {
      loading: 'A carregar a foto de perfil...',
      success: () => 'Foto de perfil atualizada com sucesso.',
      error: (data) => `Erro ao carregar a foto - ${data?.response?.data?.message}`,
    })
    return uploadPromise
  }
  const postLogin = async (credentials) => {
    const response = await axios.post('/login', credentials)
    setAuthenticationHeader(response.data.token)
    return response.data
  }
  const postRegister = async (payload) => {
    const response = await axios.post('/register', payload)
    setAuthenticationHeader(response.data.token)
    return response.data
  }
  const postLogout = async () => {
    await axios.post('/logout')
    resetAuthenticationHeader()
  }

  // Settings
  const getPublicSettings = () => axios.get('/settings/public')

  // Games / history
  const getGames = (params) => axios.get('/games', { params })
  const getGame = (id) => axios.get(`/games/${id}`)
  const getMyGames = (params) => axios.get('/users/me/games', { params })

  // Leaderboard / players
  const getLeaderboard = (params) => axios.get('/leaderboard', { params })
  const getPlayer = (id) => axios.get(`/players/${id}`)

  // Wallet
  const getWallet = () => axios.get('/wallet')
  const getTransactions = (params) => axios.get('/wallet/transactions', { params })
  const deposit = (payload, idempotencyKey) =>
    axios.post('/wallet/deposit', payload, {
      headers: idempotencyKey ? { 'Idempotency-Key': idempotencyKey } : undefined,
    })
  const withdraw = (payload, idempotencyKey) =>
    axios.post('/wallet/withdraw', payload, {
      headers: idempotencyKey ? { 'Idempotency-Key': idempotencyKey } : undefined,
    })

  // Tournaments
  const getTournaments = (params) => axios.get('/tournaments', { params })
  const getTournament = (id) => axios.get(`/tournaments/${id}`)
  const getMyTournaments = (params) => axios.get('/users/me/tournaments', { params })
  const joinTournament = (id) => axios.post(`/tournaments/${id}/join`)
  const leaveTournament = (id) => axios.delete(`/tournaments/${id}/join`)

  // Admin (minimal)
  const getAdminUsers = (params) => axios.get('/admin/users', { params })
  const getAdminStats = () => axios.get('/admin/status')
  const getAdminSettings = () => axios.get('/admin/settings')
  const updateAdminSettings = (payload) => axios.put('/admin/settings', payload)

  return {
    token,
    setAuthenticationHeader,
    resetAuthenticationHeader,
    getMetadata,
    getAuthUser,
    putUser,
    patchUserPhoto,
    uploadProfilePhoto,
    postLogin,
    postRegister,
    postLogout,
    getPublicSettings,
    getGames,
    getGame,
    getMyGames,
    getLeaderboard,
    getPlayer,
    getWallet,
    getTransactions,
    deposit,
    withdraw,
    getTournaments,
    getTournament,
    getMyTournaments,
    joinTournament,
    leaveTournament,
    getAdminUsers,
    getAdminStats,
    getAdminSettings,
    updateAdminSettings,
  }
})
