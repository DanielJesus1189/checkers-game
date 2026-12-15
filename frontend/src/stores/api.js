import { defineStore } from 'pinia'
import axios from 'axios'
import { inject, ref } from 'vue'
import { toast } from 'vue-sonner'

export const useAPIStore = defineStore('api', () => {
  const appSettings = inject('appSettings')
  axios.defaults.baseURL = appSettings.apiBaseUrl

  const token = ref(sessionStorage.getItem('token') || undefined)
  if (token.value) {
    setAuthenticationHeader(token.value)
  }

  function setAuthenticationHeader(value) {
    token.value = value
    sessionStorage.setItem('token', value)
    axios.defaults.headers.common.Authorization = `Bearer ${value}`
  }

  function resetAuthenticationHeader() {
    token.value = undefined
    sessionStorage.removeItem('token')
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

  // Administration
  const getAdminUsers = (params) => axios.get('/admin/users', { params })
  const getAdminUser = (id) => axios.get(`/admin/users/${id}`)
  const createAdminUser = (payload) => axios.post('/admin/users', payload)
  const blockAdminUser = (id, reason) => axios.patch(`/admin/users/${id}/block`, { reason })
  const unblockAdminUser = (id) => axios.patch(`/admin/users/${id}/unblock`)
  const updateAdminUserRole = (id, role) => axios.patch(`/admin/users/${id}/role`, { role })
  const deleteAdminUser = (id) => axios.delete(`/admin/users/${id}`)
  const restoreAdminUser = (id) => axios.post(`/admin/users/${id}/restore`)
  const updateAdminUserNote = (id, note) => axios.patch(`/admin/users/${id}/note`, { note })
  const getAdminStats = (params) => axios.get('/admin/stats', { params })
  const getAdminSettings = () => axios.get('/admin/settings')
  const updateAdminSettings = (payload) => axios.put('/admin/settings', payload)
  const getAdminLedger = (params) => axios.get('/admin/ledger', { params })
  const exportAdminLedger = (params) =>
    axios.get('/admin/ledger/export', { params, responseType: 'blob' })
  const getAdminLedgerReconciliation = () => axios.get('/admin/ledger/reconciliation')
  const getAdminTransaction = (id) => axios.get(`/admin/transactions/${id}`)
  const getAdminLogs = (params) => axios.get('/admin/logs', { params })
  const createAdminTournament = (payload) => axios.post('/admin/tournaments', payload)
  const updateAdminTournament = (id, payload) => axios.put(`/admin/tournaments/${id}`, payload)
  const startAdminTournament = (id) => axios.post(`/admin/tournaments/${id}/start`)
  const cancelAdminTournament = (id) => axios.post(`/admin/tournaments/${id}/cancel`)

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
    getAdminUser,
    createAdminUser,
    blockAdminUser,
    unblockAdminUser,
    updateAdminUserRole,
    deleteAdminUser,
    restoreAdminUser,
    updateAdminUserNote,
    getAdminStats,
    getAdminSettings,
    updateAdminSettings,
    getAdminLedger,
    exportAdminLedger,
    getAdminLedgerReconciliation,
    getAdminTransaction,
    getAdminLogs,
    createAdminTournament,
    updateAdminTournament,
    startAdminTournament,
    cancelAdminTournament,
  }
})
