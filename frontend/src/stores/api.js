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

  const getGames = () => axios.get('/games')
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
      loading: 'Uploading profile photo...',
      success: () => 'Profile photo uploaded successfully',
      error: (data) => `Error uploading photo - ${data?.response?.data?.message}`,
    })
    return uploadPromise
  }

  const postLogin = async (credentials) => {
    const response = await axios.post('/login', credentials)
    setAuthenticationHeader(response.data.token)
    return response.data
  }

  const postLogout = async () => {
    await axios.post('/logout')
    resetAuthenticationHeader()
  }

  return {
    token,
    setAuthenticationHeader,
    resetAuthenticationHeader,
    getGames,
    getMetadata,
    getAuthUser,
    putUser,
    patchUserPhoto,
    uploadProfilePhoto,
    postLogin,
    postLogout,
  }
})
