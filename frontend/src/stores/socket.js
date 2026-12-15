import { defineStore } from 'pinia'
import { inject, ref } from 'vue'
import { toast } from 'vue-sonner'

import router from '@/router'
import { useAuthStore } from './auth'
import { useSettingsStore } from './settings'
import { useWalletStore } from './wallet'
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
  const walletStore = useWalletStore()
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

  // Tournaments (Phase 14)
  const tournamentPendingMatches = ref([])
  const tournamentBracket = ref(null)
  const tournamentToast = ref(null)
  const tournamentOutcome = ref(null)

  let joinedToken = null

  const currentToken = () => sessionStorage.getItem('token') || null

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

  const clearLocalGameState = () => {
    activeGameId.value = null
    queueStatus.value = 'idle'
    queueEntryFee.value = 0
    queueRank.value = null
    queueWindowSize.value = 0
    queueWaitedSeconds.value = 0
    lastSettlement.value = null
    watchingGameId.value = null
    tournamentPendingMatches.value = []
    tournamentBracket.value = null
    tournamentToast.value = null
    tournamentOutcome.value = null
  }

  const emitLeave = () => {
    if (joined.value) socket.emit('leave')
    joined.value = false
    joinedToken = null
    identity.value = null
    socket.auth = {}
    clearLocalGameState()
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
      authError.value = error.message || 'Não foi possível validar a sessão.'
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
    if (payload?.type !== 'tournament' && !payload?.tournament) return

    const userId = authStore.currentUser?.id
    const ownBalance = payload?.you?.balance
      ?? payload?.settlement?.balances?.find((entry) => String(entry.user_id) === String(userId))?.balance
    if (authStore.currentUser && typeof ownBalance === 'number') {
      authStore.currentUser.balance = ownBalance
    }

    const ownRank = payload?.you?.rankAfter
      ?? payload?.players?.[payload?.you?.color]?.rankAfter
    if (authStore.currentUser && typeof ownRank === 'number') {
      authStore.currentUser.rank = ownRank
    }

    const result = payload?.tournament?.result
    const prize = Number(payload?.you?.prize ?? payload?.prize ?? 0)
    const currency = settingsStore.currencyName || settingsStore.currencySymbol || 'moeda virtual'
    const prizeText = prize > 0 ? ` Prémio: ${prize} ${currency}.` : ''
    const messages = {
      champion: 'És o campeão do torneio!',
      advanced: 'Avançaste para a próxima fase.',
      eliminated: 'Foste eliminado do torneio.',
      rematch: 'A partida terminou empatada. Vai haver nova partida com as cores trocadas.',
    }
    const message = messages[result]
    if (message) {
      tournamentOutcome.value = {
        type: result,
        message: `${message}${prizeText}`,
        tournamentId: payload.tournament.tournament_id,
        matchId: payload.tournament.match_id,
        expiresAt: Date.now() + 15_000,
      }
      toast[result === 'eliminated' ? 'error' : 'success'](`${message}${prizeText}`)
    }
  }

  const handleWalletUpdated = (payload = {}) => {
    if (authStore.currentUser && typeof payload?.balance === 'number') {
      authStore.currentUser.balance = payload.balance
    }
    if (typeof payload?.balance === 'number') {
      walletStore.balance = payload.balance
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

  const createBotGame = ({ level = 1, color = 'white', clockSeconds = 600, isPublic = true } = {}) => {
    socket.emit('create-bot-game', { level, color, clockSeconds, isPublic })
  }

  const unwatchGame = (gameId = watchingGameId.value) => {
    if (gameId && socket.connected) socket.emit('unwatch-game', { gameId })
    if (!gameId || gameId === watchingGameId.value) watchingGameId.value = null
  }

  const upsertPendingMatch = (match) => {
    if (!match?.matchId) return
    tournamentOutcome.value = null
    const list = tournamentPendingMatches.value.filter((m) => m.matchId !== match.matchId)
    list.push({ ...match, receivedAt: Date.now() })
    tournamentPendingMatches.value = list
  }

  const removePendingMatch = (matchId) => {
    tournamentPendingMatches.value = tournamentPendingMatches.value.filter((m) => m.matchId !== Number(matchId) && m.matchId !== matchId)
  }

  const handleMyTournamentMatches = (payload = []) => {
    tournamentPendingMatches.value = Array.isArray(payload)
      ? payload.map((match) => ({ ...match, receivedAt: Date.now() }))
      : []
  }

  const handleTournamentMatchReady = (payload = {}) => {
    upsertPendingMatch(payload)
    const roundLabels = {
      final: 'final',
      semifinal: 'meias-finais',
      quarterfinal: 'quartos de final',
    }
    const round = roundLabels[payload.roundLabelKey] ?? `ronda ${payload.round ?? ''}`.trim()
    const rematchText = payload.rematch ? ' É uma desforra com as cores trocadas.' : ''
    toast.message(`Partida pronta: ${round}${payload?.opponent?.nickname ? ` contra ${payload.opponent.nickname}` : ''}.${rematchText}`)
  }

  const handleTournamentMatchUpdate = (payload = {}) => {
    const match = tournamentPendingMatches.value.find((m) => Number(m.matchId) === Number(payload.matchId))
    if (match) {
      match.checkedIn = payload.checkedIn ?? match.checkedIn
      tournamentPendingMatches.value = [...tournamentPendingMatches.value]
    }
  }

  const handleTournamentMatchStart = async (payload = {}) => {
    if (payload?.matchId) removePendingMatch(payload.matchId)
    if (payload?.gameId) {
      activeGameId.value = payload.gameId
      await router.push({ name: 'live-game', params: { id: payload.gameId } })
    }
  }

  const handleTournamentWalkover = (payload = {}) => {
    if (payload?.matchId) removePendingMatch(payload.matchId)
    const youWon = payload?.winner === 'you'
    const message = youWon ? 'Venceste por falta de comparência.' : 'Perdeste por falta de comparência.'
    tournamentOutcome.value = { type: youWon ? 'advanced' : 'eliminated', message, tournamentId: payload.tournamentId, expiresAt: Date.now() + 15_000 }
    toast[youWon ? 'success' : 'error'](message)
  }

  const handleTournamentAdvanced = (payload = {}) => {
    removePendingMatch(payload.matchId)
    const currency = settingsStore.currencyName || settingsStore.currencySymbol || 'moeda virtual'
    const prizeText = Number(payload?.prize) > 0 ? ` Prémio: ${payload.prize} ${currency}.` : ''
    const message = `Avançaste no torneio.${prizeText}`
    tournamentOutcome.value = { type: 'advanced', message, tournamentId: payload.tournamentId, matchId: payload.matchId, expiresAt: Date.now() + 15_000 }
    if (Number(lastSettlement.value?.tournament?.match_id) !== Number(payload.matchId)) toast.success(message)
  }
  const handleTournamentEliminated = (payload = {}) => {
    removePendingMatch(payload.matchId)
    const currency = settingsStore.currencyName || settingsStore.currencySymbol || 'moeda virtual'
    const prizeText = Number(payload?.prize) > 0 ? ` Prémio: ${payload.prize} ${currency}.` : ''
    const message = `Foste eliminado do torneio.${prizeText}`
    tournamentOutcome.value = { type: 'eliminated', message, tournamentId: payload.tournamentId, matchId: payload.matchId, expiresAt: Date.now() + 15_000 }
    if (Number(lastSettlement.value?.tournament?.match_id) !== Number(payload.matchId)) toast.error(message)
  }
  const handleTournamentFinished = (payload = {}) => {
    const currency = settingsStore.currencyName || settingsStore.currencySymbol || 'moeda virtual'
    const prizeText = Number(payload?.prize) > 0 ? ` Prémio: ${payload.prize} ${currency}.` : ''
    const message = payload?.youAreChampion
      ? `És o campeão do torneio!${prizeText}`
      : `Torneio terminado. Campeão: ${payload?.champion?.nickname ?? '-'}.`
    tournamentOutcome.value = { type: payload?.youAreChampion ? 'champion' : 'finished', message, tournamentId: payload.tournamentId, expiresAt: Date.now() + 15_000 }
    const alreadyAnnounced = Number(lastSettlement.value?.tournament?.tournament_id) === Number(payload?.tournamentId)
      && lastSettlement.value?.tournament?.status === 'finished'
    if (!alreadyAnnounced) toast[payload?.youAreChampion ? 'success' : 'message'](message)
  }
  const handleTournamentCancelled = (payload = {}) => {
    tournamentPendingMatches.value = tournamentPendingMatches.value.filter((m) => Number(m.tournamentId) !== Number(payload?.tournamentId))
    const message = 'Torneio cancelado. As entradas foram devolvidas pela API.'
    tournamentOutcome.value = { type: 'cancelled', message, tournamentId: payload.tournamentId, expiresAt: Date.now() + 15_000 }
    toast.message(message)
  }
  const handleTournamentBracket = (payload = {}) => { tournamentBracket.value = payload }

  const checkInTournament = (tournamentId, matchId) => {
    socket.emit('tournament-checkin', { tournamentId, matchId })
  }
  const subscribeTournament = (tournamentId) => { if (tournamentId) socket.emit('tournament-subscribe', { tournamentId: Number(tournamentId) }) }
  const unsubscribeTournament = (tournamentId) => { socket.emit('tournament-unsubscribe', tournamentId ? { tournamentId: Number(tournamentId) } : {}) }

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

  const handleTournaments = () => {
    socket.off('my-tournament-matches', handleMyTournamentMatches)
    socket.on('my-tournament-matches', handleMyTournamentMatches)
    socket.off('tournament-match-ready', handleTournamentMatchReady)
    socket.on('tournament-match-ready', handleTournamentMatchReady)
    socket.off('tournament-match-update', handleTournamentMatchUpdate)
    socket.on('tournament-match-update', handleTournamentMatchUpdate)
    socket.off('tournament-match-start', handleTournamentMatchStart)
    socket.on('tournament-match-start', handleTournamentMatchStart)
    socket.off('tournament-walkover', handleTournamentWalkover)
    socket.on('tournament-walkover', handleTournamentWalkover)
    socket.off('tournament-advanced', handleTournamentAdvanced)
    socket.on('tournament-advanced', handleTournamentAdvanced)
    socket.off('tournament-eliminated', handleTournamentEliminated)
    socket.on('tournament-eliminated', handleTournamentEliminated)
    socket.off('tournament-finished', handleTournamentFinished)
    socket.on('tournament-finished', handleTournamentFinished)
    socket.off('tournament-cancelled', handleTournamentCancelled)
    socket.on('tournament-cancelled', handleTournamentCancelled)
    socket.off('tournament-bracket', handleTournamentBracket)
    socket.on('tournament-bracket', handleTournamentBracket)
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
    createBotGame,
    clearSpectatorState,
    handleConnection,
    handleErrorMessages,
    handleRanked,
    handleTournaments,
    tournamentPendingMatches,
    tournamentBracket,
    tournamentToast,
    tournamentOutcome,
    checkInTournament,
    subscribeTournament,
    unsubscribeTournament,
  }
})
