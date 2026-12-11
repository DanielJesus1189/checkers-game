import { defineStore } from 'pinia'
import { inject, ref } from 'vue'
import { toast } from 'vue-sonner'

export const useSocketStore = defineStore('socket', () => {
  const socket = inject('socket')
  const joined = ref(false)
  const connected = ref(socket.connected)

  const emitJoin = (token) => {
    if (joined.value || !socket.connected || !token) return
    socket.auth = { token }
    socket.emit('join', { token })
  }

  const emitLeave = () => {
    if (!joined.value) {
      socket.auth = {}
      return
    }
    socket.emit('leave')
    joined.value = false
    socket.auth = {}
  }

  const handleConnect = () => {
    connected.value = true
    const token = localStorage.getItem('token')
    if (token) emitJoin(token)
  }
  const handleDisconnect = () => {
    connected.value = false
    joined.value = false
  }
  const handleJoinConfirmed = () => {
    joined.value = true
  }
  const handleAuthError = (error) => {
    joined.value = false
    if (error?.code === 'missing_token') {
      socket.auth = {}
    }
  }
  const handleSocketAuthError = (error) => {
    if (error?.code === 'blocked') {
      toast.error(error?.message || 'Esta conta está bloqueada.')
      return
    }
    if (error?.code === 'invalid_token' || error?.code === 'missing_token') {
      return
    }
    if (error?.message) {
      toast.error(error.message)
    }
  }
  const handleGameError = (error) => {
    toast.error(error?.message || 'Ocorreu um erro no jogo.')
  }

  const handleConnection = () => {
    socket.off('connect', handleConnect)
    socket.on('connect', handleConnect)
    socket.off('disconnect', handleDisconnect)
    socket.on('disconnect', handleDisconnect)
    socket.off('join-confirmed', handleJoinConfirmed)
    socket.on('join-confirmed', handleJoinConfirmed)
    socket.off('auth-error', handleAuthError)
    socket.on('auth-error', handleAuthError)
  }

  const handleErrorMessages = () => {
    socket.off('auth-error', handleSocketAuthError)
    socket.on('auth-error', handleSocketAuthError)
    socket.off('game-error', handleGameError)
    socket.on('game-error', handleGameError)
  }

  return {
    joined,
    connected,
    emitJoin,
    emitLeave,
    handleConnection,
    handleErrorMessages,
  }
})
