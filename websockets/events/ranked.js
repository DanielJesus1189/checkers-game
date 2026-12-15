import { config } from '../services/config.js'
import { cancelGameRecord, createGameRecord, verifyToken } from '../services/apiClient.js'
import { buildSnapshot } from '../services/gameView.js'
import { currentWindow, findMatch } from '../services/matchmaking.js'
import { consume } from '../services/rateLimit.js'
import { getSettings } from '../services/settings.js'
import {
    enqueueRankedCancel,
    emitWalletUpdates,
    journalRankedGame,
    processRankedOutboxEntry,
    recoverRankedJournal,
} from '../services/rankedSettlement.js'
import {
    flushOutbox,
    initOutbox,
    startOutboxWorker,
    stopOutboxWorker,
} from '../services/outbox.js'
import { initJournal, removeJournalEntry, resetJournal } from '../services/journal.js'
import {
    createRankedGame,
    findActiveGameFor,
    removeGame,
    startRankedGame,
} from '../state/game.js'
import { getSession, isIdentityConnected, socketsFor } from '../state/connection.js'
import { notifyLiveGamesChanged } from './game.js'
import {
    addQueueEntry,
    cancelQueueDisconnect,
    clearRankedQueue,
    getQueueEntry,
    isQueued,
    queueEntries,
    removeQueueEntry,
    scheduleQueueDisconnect,
} from '../state/rankedQueue.js'

const ERROR_MESSAGES = {
    not_joined: 'Ainda não entraste no servidor de jogo.',
    rate_limited: 'Demasiados pedidos. Tenta novamente dentro de instantes.',
    ranked_disabled: 'Os jogos competitivos estão temporariamente indisponíveis.',
    ranked_requires_login: 'Inicia sessão para jogar jogos competitivos.',
    already_queued: 'Já estás na fila competitiva.',
    already_in_game: 'Já tens um jogo activo.',
    ranked_insufficient_balance: 'Não tens saldo suficiente para a entrada deste jogo.',
    ranked_unavailable: 'Não foi possível iniciar o jogo competitivo. Tenta novamente.',
    blocked: 'Esta conta está bloqueada.',
}

const RATE_LIMITS = {
    'ranked-queue': { capacity: 5, refillIntervalMs: 3000 },
    'ranked-cancel': { capacity: 10, refillIntervalMs: 2000 },
}

const pendingQueue = new Set()
let matchTimer = null
let updateTimer = null
let matching = false
let started = false

const delay = (ms) =>
    new Promise((resolve) => {
        const timer = setTimeout(resolve, ms)
        timer.unref?.()
    })

const roomFor = (gameId) => `game-${gameId}`

const emitError = (socket, code) => {
    socket.emit('game-error', { code, message: ERROR_MESSAGES[code] ?? 'Ocorreu um erro.' })
}

const emitToIdentity = (io, identityKey, event, payload) => {
    if (!identityKey) return
    for (const socketId of socketsFor(identityKey)) {
        io.sockets.sockets.get(socketId)?.emit(event, payload)
    }
}

const emitErrorToIdentity = (io, identityKey, code, extra = {}) => {
    emitToIdentity(io, identityKey, 'game-error', {
        code,
        message: ERROR_MESSAGES[code] ?? 'Ocorreu um erro.',
        ...extra,
    })
}

const socketRateLimited = (socket, action) => {
    if (consume(socket.id, action, RATE_LIMITS[action])) return false
    emitError(socket, 'rate_limited')
    return true
}

const joinPlayerSocketsToRoom = (io, game) => {
    for (const color of ['white', 'black']) {
        const identityKey = game[color]?.identityKey
        if (!identityKey) continue
        for (const socketId of socketsFor(identityKey)) {
            io.sockets.sockets.get(socketId)?.join(roomFor(game.id))
        }
    }
}

const emitMatchToPlayer = (io, game, color) => {
    const identityKey = game[color]?.identityKey
    if (!identityKey) return
    emitToIdentity(io, identityKey, 'game-change', { game: buildSnapshot(game, color) })
    emitToIdentity(io, identityKey, 'match-found', { gameId: game.id })
}

const queuePayloadFor = (entry, now = Date.now()) => ({
    entryFee: getSettings().rankedEntryFee,
    rank: entry.rank,
    windowSize: currentWindow(entry.joinedAt, now, config),
})

const queuePlayer = async (io, socket) => {
    const session = getSession(socket.id)
    if (!session) return emitError(socket, 'not_joined')
    if (!config.rankedEnabled) return emitError(socket, 'ranked_disabled')

    const identityKey = session.identityKey
    if (!session.token || session.identity?.isGuest) {
        return emitError(socket, 'ranked_requires_login')
    }
    if (isQueued(identityKey) || pendingQueue.has(identityKey)) {
        return emitError(socket, 'already_queued')
    }
    if (findActiveGameFor(identityKey)) return emitError(socket, 'already_in_game')

    pendingQueue.add(identityKey)
    try {
        let user
        try {
            user = await verifyToken(session.token)
        } catch (error) {
            if (error?.status === 403) return emitError(socket, 'blocked')
            console.error(`[Ranked] Could not verify identity before queueing: ${error?.message}`)
            return emitError(socket, 'ranked_unavailable')
        }

        if (!user?.id) return emitError(socket, 'ranked_requires_login')
        if (user.blocked) return emitError(socket, 'blocked')

        const entryFee = getSettings().rankedEntryFee
        if (Number(user.balance) < entryFee) {
            return emitError(socket, 'ranked_insufficient_balance')
        }

        // Re-check after the async API call.
        if (isQueued(identityKey) || findActiveGameFor(identityKey)) {
            return emitError(socket, 'already_queued')
        }

        const entry = addQueueEntry({
            identityKey,
            id: user.id,
            nickname: user.nickname,
            rank: user.rank,
            balance: user.balance,
            joinedAt: Date.now(),
        })
        cancelQueueDisconnect(identityKey)
        emitToIdentity(io, identityKey, 'queue-joined', queuePayloadFor(entry))
    } finally {
        pendingQueue.delete(identityKey)
    }
}

const cancelQueueing = (io, socket) => {
    const session = getSession(socket.id)
    if (!session) return emitError(socket, 'not_joined')

    cancelQueueDisconnect(session.identityKey)
    const entry = removeQueueEntry(session.identityKey)
    if (entry) {
        emitToIdentity(io, session.identityKey, 'queue-left', { reason: 'cancelled' })
    }
}

const requeue = (io, entry) => {
    if (!entry?.identityKey) return
    if (!isIdentityConnected(entry.identityKey)) return
    if (isQueued(entry.identityKey) || findActiveGameFor(entry.identityKey)) return

    const record = addQueueEntry(entry)
    cancelQueueDisconnect(entry.identityKey)
    emitToIdentity(io, entry.identityKey, 'queue-joined', queuePayloadFor(record))
}

const sideFromError = (error) => {
    const errors = error?.data?.errors ?? {}
    if (errors.player1_id) return 'white'
    if (errors.player2_id) return 'black'
    if (errors.player_1_id) return 'white'
    if (errors.player_2_id) return 'black'
    return null
}

const createWithRetry = async (payload) => {
    for (let attempt = 1; attempt <= config.rankedStartAttempts; attempt += 1) {
        try {
            return { ok: true, body: await createGameRecord(payload) }
        } catch (error) {
            const definitive = Boolean(
                error?.status && error.status < 500 && error.status !== 408 && error.status !== 429,
            )
            if (definitive) return { ok: false, definitive: true, error }
            if (attempt === config.rankedStartAttempts) {
                return { ok: false, definitive: false, error }
            }
            await delay(config.persistenceRetryDelayMs * 2 ** (attempt - 1))
        }
    }
    return { ok: false, definitive: false, error: new Error('create retries exhausted') }
}

const cancelWithRetry = async (gameId) => {
    for (let attempt = 1; attempt <= config.rankedStartAttempts; attempt += 1) {
        try {
            const body = await cancelGameRecord(gameId)
            return { confirmed: true, body }
        } catch (error) {
            if (error?.status === 404 || error?.status === 409) return { confirmed: true, body: null }
            if (attempt === config.rankedStartAttempts) return { confirmed: false, body: null }
            await delay(config.persistenceRetryDelayMs * 2 ** (attempt - 1))
        }
    }
    return { confirmed: false, body: null }
}

const handleStartFailure = async (io, game, entriesByColor, error) => {
    removeGame(game.id)

    const status = error?.status ?? null
    const shortSide = sideFromError(error)

    if (status === 422 && shortSide) {
        // API rejected the whole transaction (no charges). The named side lacks funds.
        emitErrorToIdentity(io, game[shortSide].identityKey, 'ranked_insufficient_balance')
        const other = shortSide === 'white' ? 'black' : 'white'
        requeue(io, entriesByColor[other])
        await removeJournalEntry(game.id)
        return
    }

    if (status && status < 500 && status !== 408 && status !== 429) {
        // Definitive API rejection: atomic, no charges.
        const code = status === 403 ? 'blocked' : 'ranked_unavailable'
        if (shortSide) {
            emitErrorToIdentity(io, game[shortSide].identityKey, code)
            const other = shortSide === 'white' ? 'black' : 'white'
            requeue(io, entriesByColor[other])
        } else {
            emitErrorToIdentity(io, game.white.identityKey, 'ranked_unavailable')
            emitErrorToIdentity(io, game.black.identityKey, 'ranked_unavailable')
        }
        await removeJournalEntry(game.id)
        return
    }

    // Ambiguous: the create may have charged both entries. Cancel (idempotent)
    // and fall back to the durable outbox if the cancel cannot be confirmed.
    const cancellation = await cancelWithRetry(game.id)
    if (cancellation.confirmed) {
        emitWalletUpdates(io, {
            white: { id: game.white.id, identityKey: game.white.identityKey },
            black: { id: game.black.id, identityKey: game.black.identityKey },
        }, cancellation.body?.settlement?.balances)
        await removeJournalEntry(game.id)
    } else {
        await enqueueRankedCancel({
            gameId: game.id,
            players: {
                white: {
                    id: game.white.id,
                    nickname: game.white.nickname,
                    identityKey: game.white.identityKey,
                },
                black: {
                    id: game.black.id,
                    nickname: game.black.nickname,
                    identityKey: game.black.identityKey,
                },
            },
            entryFee: game.entryFee,
            reason: 'start_failed',
        })
    }

    const refunded = cancellation.body !== null
    emitErrorToIdentity(io, game.white.identityKey, 'ranked_unavailable', { refunded })
    emitErrorToIdentity(io, game.black.identityKey, 'ranked_unavailable', { refunded })
}

const beginRankedGame = async (io, first, second) => {
    const settings = getSettings()
    const entryFee = settings.rankedEntryFee
    const clockMs = Math.max(1, Math.round(settings.gameClockSeconds * 1000))

    let game
    try {
        game = createRankedGame(
            { ...first, isGuest: false },
            { ...second, isGuest: false },
            { clockMs, entryFee },
        )
    } catch (error) {
        console.error(`[Ranked] Could not create game: ${error.message}`)
        requeue(io, first)
        requeue(io, second)
        return
    }

    await journalRankedGame(game)

    const payload = {
        uuid: game.id,
        type: 'R',
        player1_id: game.white.id,
        player2_id: game.black.id,
        bot_level: null,
        is_public: true,
    }

    const result = await createWithRetry(payload)

    if (!result.ok) {
        const byIdentity = {
            [first.identityKey]: first,
            [second.identityKey]: second,
        }
        await handleStartFailure(
            io,
            game,
            {
                white: byIdentity[game.white.identityKey] ?? first,
                black: byIdentity[game.black.identityKey] ?? second,
            },
            result.error,
        )
        return
    }

    emitWalletUpdates(io, game, result.body?.settlement?.balances)
    startRankedGame(game)
    joinPlayerSocketsToRoom(io, game)
    emitMatchToPlayer(io, game, 'white')
    emitMatchToPlayer(io, game, 'black')
    notifyLiveGamesChanged(io)
}

const tick = async (io) => {
    if (matching) return
    matching = true
    try {
        const now = Date.now()
        const timeoutMs = Math.max(0, config.queueTimeoutSeconds * 1000)

        for (const entry of queueEntries()) {
            if (now - entry.joinedAt < timeoutMs) continue
            removeQueueEntry(entry.identityKey)
            emitToIdentity(io, entry.identityKey, 'queue-left', { reason: 'timeout' })
        }

        const pair = findMatch(queueEntries(), now, config)
        if (!pair) return

        const first = removeQueueEntry(pair[0])
        const second = removeQueueEntry(pair[1])
        if (!first || !second) {
            if (first) requeue(io, first)
            if (second) requeue(io, second)
            return
        }

        await beginRankedGame(io, first, second)
    } finally {
        matching = false
    }
}

const broadcastQueueUpdates = (io) => {
    const now = Date.now()
    for (const entry of queueEntries()) {
        emitToIdentity(io, entry.identityKey, 'queue-update', {
            waitedSeconds: Math.floor((now - entry.joinedAt) / 1000),
            windowSize: currentWindow(entry.joinedAt, now, config),
        })
    }
}

export const handleRankedEvents = (io, socket) => {
    socket.on('ranked-queue', () => {
        if (socketRateLimited(socket, 'ranked-queue')) return
        void queuePlayer(io, socket)
    })

    socket.on('ranked-cancel', () => {
        if (socketRateLimited(socket, 'ranked-cancel')) return
        cancelQueueing(io, socket)
    })
}

export const handleRankedIdentityGone = (io, session) => {
    const identityKey = session?.identityKey
    if (!config.rankedEnabled || !identityKey || !isQueued(identityKey)) return

    scheduleQueueDisconnect(identityKey, config.queueDisconnectGraceSeconds * 1000, () => {
        if (isIdentityConnected(identityKey)) return
        removeQueueEntry(identityKey)
    })
}

export const handleRankedReconnect = (identityKey) => {
    cancelQueueDisconnect(identityKey)
}

export const startRanked = async (io) => {
    if (started) return
    if (!config.rankedEnabled) {
        console.log('[Ranked] Disabled (RANKED_ENABLED=false)')
        return
    }

    started = true
    await initOutbox()
    await initJournal()
    await recoverRankedJournal()
    startOutboxWorker((entry) => processRankedOutboxEntry(io, entry))

    matchTimer = setInterval(() => {
        void tick(io)
    }, Math.max(10, config.matchTickMs))
    matchTimer.unref?.()

    updateTimer = setInterval(() => broadcastQueueUpdates(io), Math.max(10, config.queueUpdateMs))
    updateTimer.unref?.()

    console.log('[Ranked] Matchmaking and settlement worker started')
}

export const shutdownRankedState = async () => {
    if (matchTimer) clearInterval(matchTimer)
    if (updateTimer) clearInterval(updateTimer)
    matchTimer = null
    updateTimer = null
    await stopOutboxWorker()
    await flushOutbox()
    clearRankedQueue()
    pendingQueue.clear()
    started = false
    matching = false
}

export const resetRankedState = async () => {
    await shutdownRankedState()
    const { resetOutbox } = await import('../services/outbox.js')
    await resetOutbox()
    await resetJournal()
}

// Export intent-check helpers for the game layer without creating an import cycle.
export const isRankedQueued = (identityKey) => getQueueEntry(identityKey) !== null
