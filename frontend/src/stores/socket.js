import { defineStore } from 'pinia'
import { inject, ref } from 'vue'
import { useAuthStore } from './auth'

export const useSocketStore = defineStore('socket', () => {
  const socket = inject('socket')
  const authStore = useAuthStore()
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

  const handleConnection = () => {
    socket.on('connect', () => {
      connected.value = true
      if (authStore.isLoggedIn) {
        emitJoin(localStorage.getItem('checkers_auth_token'))
      }
    })

    socket.on('disconnect', () => {
      connected.value = false
      joined.value = false
    })

    socket.on('auth-error', (error) => {
      console.error('[Socket] Authentication failed:', error)
      joined.value = false
    })

    socket.on('join-confirmed', () => {
      joined.value = true
    })

    socket.on('auth-error', () => {
      joined.value = false
    })
  }

  return {
    joined,
    connected,
    emitJoin,
    emitLeave,
    handleConnection,
  }
})
