import { defineStore } from 'pinia'
import { inject, ref } from 'vue'
import { toast } from 'vue-sonner'

import router from '@/router'
import { useAuthStore } from './auth'
import { useSettingsStore } from './settings'
import { gameErrorMessage } from '@/lib/labels'

const GUEST_KEY_STORAGE = 'checkers.guestKey'

const readGuestKey = () => {
  try {
    return sessionStorage.getItem(GUEST_KEY_STORAGE) || ''
  } catch {
    return ''
  }
}

const storeGuestKey = (guestKey) => {
  try {
    if (guestKey) sessionStorage.setItem(GUEST_KEY_STORAGE, guestKey)
  } catch {
    // Storage can be unavailable in private browsing; the key still lives in memory.
  }
}

export const useSocketStore = defineStore('socket', () => {
  const socket = inject('socket')
  const authStore = useAuthStore()
  const settingsStore = useSettingsStore()
  const joined = ref(false)
  const connected = ref(socket.connected)
  const identity = ref(null)
  const guestKey = ref(readGuestKey())
  const activeGameId = ref(null)
  const authError = ref('')

  const queueStatus = ref('idle') // idle | queued | matched
  const queueEntryFee = ref(0)
  const queueRank = ref(null)
  const queueWindowSize = ref(0)
  const queueWaitedSeconds = ref(0)
  const lastSettlement = ref(null)

  // Spectators (Phase 12)
  const liveGames = ref([])
  const watchingGameId = ref(null)
  const spectatorCounts = ref({})

  let joinedToken = null

  const currentToken = () => localStorage.getItem('token') || null

  /**
   * Enter the game server. Registered users are validated with their Sanctum
   * token; everyone else joins as a guest identified by a server-issued key
   * kept in sessionStorage so a refresh resumes the same seat.
   */
  const emitJoin = (token = currentToken()) => {
    if (!socket.connected) return
    const nextToken = token || null
    if (joined.value && joinedToken === nextToken) return

    const payload = {}
    if (nextToken) payload.token = nextToken
    if (guestKey.value) payload.guestKey = guestKey.value

    joinedToken = nextToken
    socket.auth = payload
    socket.emit('join', payload)
  }

  const emitLeave = () => {
    if (joined.value) socket.emit('leave')
    joined.value = false
    joinedToken = null
    identity.value = null
    socket.auth = {}
  }

  const handleConnect = () => {
    connected.value = true
    emitJoin()
  }

  const handleDisconnect = () => {
    connected.value = false
    joined.value = false
    joinedToken = null
  }

  const handleJoined = (payload = {}) => {
    joined.value = true
    authError.value = ''
    identity.value = {
      id: payload.id ?? null,
      nickname: payload.nickname ?? 'Convidado',
      rank: payload.rank ?? null,
      isGuest: Boolean(payload.isGuest),
    }
    activeGameId.value = payload.activeGameId ?? null
    if (payload.guestKey) {
      guestKey.value = payload.guestKey
      storeGuestKey(payload.guestKey)
    }
  }

  const handleAuthError = (error) => {
    joined.value = false
    joinedToken = null
    if (error?.code === 'invalid_token' || error?.code === 'blocked') {
      authError.value = error.message || 'N?o foi poss?vel validar a sess?o.'
      return
    }
    authError.value = ''
  }

  const handleSocketAuthError = (error) => {
    if (error?.code === 'missing_token') return
    if (error?.message) {
      toast.error(error.message)
    }
  }

  const handleGameError = (error) => {
    toast.error(gameErrorMessage(error?.code, error?.message))
  }

  const handleQueueJoined = (payload = {}) => {
    queueStatus.value = 'queued'
    queueEntryFee.value = payload.entryFee ?? settingsStore.rankedEntryFee ?? 0
    queueRank.value = payload.rank ?? authStore.currentUser?.rank ?? null
    queueWindowSize.value = payload.windowSize ?? 0
    queueWaitedSeconds.value = 0
  }

  const handleQueueUpdate = (payload = {}) => {
    if (queueStatus.value === 'queued') {
      queueWaitedSeconds.value = payload.waitedSeconds ?? queueWaitedSeconds.value
      queueWindowSize.value = payload.windowSize ?? queueWindowSize.value
    }
  }

  const handleQueueLeft = (payload = {}) => {
    queueStatus.value = 'idle'
    queueWindowSize.value = 0
    queueWaitedSeconds.value = 0
    if (payload?.reason === 'timeout') {
      toast.error('A procura expirou. Tenta novamente.')
    }
  }

  const handleMatchFound = async (payload = {}) => {
    queueStatus.value = 'matched'
    if (payload?.gameId) {
      activeGameId.value = payload.gameId
      if (router.currentRoute.value.name !== 'live-game' || router.currentRoute.value.params.id !== payload.gameId) {
        await router.push({ name: 'live-game', params: { id: payload.gameId } })
      }
    }
  }

  const handleGameSettled = (payload = {}) => {
    lastSettlement.value = payload
  }

  const handleWalletUpdated = (payload = {}) => {
    if (authStore.currentUser && typeof payload?.balance === 'number') {
      authStore.currentUser.balance = payload.balance
    }
  }

  const setActiveGame = (gameId) => {
    activeGameId.value = gameId ?? null
  }

  const joinRankedQueue = () => {
    socket.emit('ranked-queue')
  }

  const cancelRankedQueue = () => {
    socket.emit('ranked-cancel')
  }

  const handleLiveGames = (payload = {}) => {
    liveGames.value = Array.isArray(payload.games) ? payload.games : []
  }

  const handleSpectatorsUpdate = (payload = {}) => {
    if (!payload.gameId) return
    spectatorCounts.value = { ...spectatorCounts.value, [payload.gameId]: Number(payload.count ?? 0) }
  }

  const requestLiveGames = () => {
    if (!joined.value) return
    socket.emit('get-live-games')
  }

  const stopLiveGames = () => {
    liveGames.value = []
    if (socket.connected) socket.emit('stop-live-games')
  }

  const watchGame = (gameId) => {
    if (!gameId) return
    watchingGameId.value = gameId
    if (joined.value) socket.emit('watch-game', { gameId })
  }

  const unwatchGame = (gameId = watchingGameId.value) => {
    if (gameId && socket.connected) socket.emit('unwatch-game', { gameId })
    if (!gameId || gameId === watchingGameId.value) watchingGameId.value = null
  }

  const clearSpectatorState = () => {
    liveGames.value = []
    watchingGameId.value = null
    spectatorCounts.value = {}
  }

  const handleConnection = () => {
    socket.off('connect', handleConnect)
    socket.on('connect', handleConnect)
    socket.off('disconnect', handleDisconnect)
    socket.on('disconnect', handleDisconnect)
    socket.off('joined', handleJoined)
    socket.on('joined', handleJoined)
    socket.off('auth-error', handleAuthError)
    socket.on('auth-error', handleAuthError)
    socket.off('live-games', handleLiveGames)
    socket.on('live-games', handleLiveGames)
    socket.off('spectators-update', handleSpectatorsUpdate)
    socket.on('spectators-update', handleSpectatorsUpdate)
  }

  const handleErrorMessages = () => {
    socket.off('auth-error', handleSocketAuthError)
    socket.on('auth-error', handleSocketAuthError)
    socket.off('game-error', handleGameError)
    socket.on('game-error', handleGameError)
  }

  const handleRanked = () => {
    socket.off('queue-joined', handleQueueJoined)
    socket.on('queue-joined', handleQueueJoined)
    socket.off('queue-update', handleQueueUpdate)
    socket.on('queue-update', handleQueueUpdate)
    socket.off('queue-left', handleQueueLeft)
    socket.on('queue-left', handleQueueLeft)
    socket.off('match-found', handleMatchFound)
    socket.on('match-found', handleMatchFound)
    socket.off('game-settled', handleGameSettled)
    socket.on('game-settled', handleGameSettled)
    socket.off('wallet-updated', handleWalletUpdated)
    socket.on('wallet-updated', handleWalletUpdated)
  }

  return {
    socket,
    joined,
    connected,
    identity,
    guestKey,
    activeGameId,
    authError,
    queueStatus,
    queueEntryFee,
    queueRank,
    queueWindowSize,
    queueWaitedSeconds,
    lastSettlement,
    liveGames,
    watchingGameId,
    spectatorCounts,
    emitJoin,
    emitLeave,
    setActiveGame,
    joinRankedQueue,
    cancelRankedQueue,
    requestLiveGames,
    stopLiveGames,
    watchGame,
    unwatchGame,
    clearSpectatorState,
    handleConnection,
    handleErrorMessages,
    handleRanked,
  }
})
