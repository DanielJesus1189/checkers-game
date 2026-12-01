import { defineStore } from 'pinia'
import { inject, ref } from 'vue'
import { toast } from 'vue-sonner'

export const useSocketStore = defineStore('socket', () => {
  const socket = inject('socket')
  const joined = ref(false)
  const connected = ref(socket.connected)

  const emitJoin = (token) => {
    if (joined.value || !socket.connected) return
    socket.auth = { token }
    socket.emit('join', { token })
  }

  const emitLeave = () => {
    if (!joined.value) return
    socket.emit('leave')
    joined.value = false
  }

  const handleConnect = () => {
    connected.value = true
    const token = sessionStorage.getItem('token')
    if (token) emitJoin(token)
  }
  const handleDisconnect = () => {
    connected.value = false
    joined.value = false
  }
  const handleJoinConfirmed = () => {
    joined.value = true
  }
  const handleAuthError = () => {
    joined.value = false
  }
  const handleSocketAuthError = (error) => toast.error(error?.message || 'Socket authentication failed')
  const handleGameError = (error) => toast.error(error?.message || 'Game error')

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
