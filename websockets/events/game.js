import { config } from '../services/config.js'
import {
    buildGame,
    canOfferDraw,
    createBotGame,
    endGame,
    findActiveGameFor,
    getGame,
    getGames,
    joinGame,
    playerIdentityKey,
    playMove,
    removeGame,
} from '../state/game.js'
import { chooseMove, botNickname } from '../state/bot.js'
import { getSession, isIdentityConnected, socketsFor } from '../state/connection.js'
import {
    isWatching,
    listWatchedGameIds,
    removeGameSpectators,
    getSpectatorCount,
    unwatchGame,
    watchGame as watchGameState,
} from '../state/spectators.js'
import { buildLiveGames, buildLobbyGames, buildSnapshot, drawPolicyAllows } from '../services/gameView.js'
import { consume } from '../services/rateLimit.js'
import { getSettings } from '../services/settings.js'
import { persistGameFinish, persistGameStart } from '../services/persistence.js'
import { enqueueTournamentFinish } from '../services/tournamentSettlement.js'
import { enqueueRankedFinish } from '../services/rankedSettlement.js'
import { flushOutbox } from '../services/outbox.js'
import { isRankedQueued } from './ranked.js'

const ERROR_MESSAGES = {
    invalid_payload: 'Os dados enviados são inválidos.',
    game_not_found: 'Jogo não encontrado.',
    game_not_started: 'O jogo ainda não começou.',
    game_not_available: 'Este jogo já não está disponível.',
    game_over: 'O jogo já terminou.',
    not_a_player: 'Não participas neste jogo.',
    not_your_turn: 'Não é a tua vez de jogar.',
    not_joined: 'Ainda não entraste no servidor de jogo.',
    already_in_game: 'Já tens um jogo ativo.',
    own_game: 'Não podes entrar no teu próprio jogo.',
    invalid_path: 'O caminho da jogada é inválido.',
    illegal_move: 'Jogada ilegal.',
    capture_mandatory: 'É obrigatório capturar.',
    maximum_capture_required: 'Tens de completar a captura máxima.',
    draw_not_allowed: 'Não é possível propor empate nesta posição.',
    draw_offer_pending: 'Já existe uma proposta de empate pendente.',
    rate_limited: 'Demasiados pedidos. Tenta novamente dentro de instantes.',
    ranked_cannot_cancel: 'Os jogos competitivos não podem ser cancelados.',
    already_player: 'Já participas neste jogo.',
    too_many_spectators: 'Este jogo atingiu o limite de espectadores.',
    too_many_watching: 'Estás a assistir ao número máximo de jogos em simultâneo.',
    server_busy: 'O servidor está ocupado. Tenta novamente dentro de instantes.',
    internal_error: 'Ocorreu um erro inesperado no servidor.',
}

const RATE_LIMITS = {
    'create-game': { capacity: 5, refillIntervalMs: 4000 },
    'create-bot-game': { capacity: 5, refillIntervalMs: 4000 },
    'join-game': { capacity: 10, refillIntervalMs: 2000 },
    'make-move': { capacity: 40, refillIntervalMs: 150 },
    resign: { capacity: 5, refillIntervalMs: 2000 },
    'offer-draw': { capacity: 5, refillIntervalMs: 2000 },
    'accept-draw': { capacity: 5, refillIntervalMs: 2000 },
    'decline-draw': { capacity: 5, refillIntervalMs: 2000 },
    'rejoin-game': { capacity: 10, refillIntervalMs: 2000 },
    'get-live-games': { capacity: 10, refillIntervalMs: 2000 },
    'watch-game': { capacity: 15, refillIntervalMs: 2000 },
    'unwatch-game': { capacity: 15, refillIntervalMs: 2000 },
}

const graceTimers = new Map()
const waitingTimers = new Map()
const dropTimers = new Map()
const botTimers = new Map()

const roomFor = (gameId) => `game-${gameId}`
const spectatorRoomFor = (gameId) => `game-${gameId}-spectators`

const isBotGame = (game) => game?.type === 'bot'

const clearBotTimer = (gameId) => {
    const timer = botTimers.get(gameId)
    if (timer) clearTimeout(timer)
    botTimers.delete(gameId)
}

const botDelayMs = () => {
    const min = Math.max(0, Number(config.botDelayMinMs ?? 0))
    const max = Math.max(min, Number(config.botDelayMaxMs ?? min))
    if (max <= 0) return 0
    return min + Math.floor(Math.random() * (max - min + 1))
}

const activeBotGameCount = () =>
    getGames().filter((game) => game.type === 'bot' && game.status !== 'ended').length

const liveListSockets = new Set()
const spectatorDropTimers = new Map() // key `:` -> timeout
const liveDirtyAt = { last: 0, timer: null }
const spectatorCountDirty = new Map() // gameId -> { last, timer }

const clearSpectatorDropTimer = (gameId, socketId) => {
    const key = `${gameId}:${socketId}`
    const timer = spectatorDropTimers.get(key)
    if (timer) clearTimeout(timer)
    spectatorDropTimers.delete(key)
}

const emitSpectatorsUpdateNow = (io, gameId) => {
    const payload = { gameId, count: getSpectatorCount(gameId) }
    io.to(roomFor(gameId)).emit('spectators-update', payload)
    io.to(spectatorRoomFor(gameId)).emit('spectators-update', payload)
}

const scheduleSpectatorsUpdate = (io, gameId) => {
    const now = Date.now()
    const state = spectatorCountDirty.get(gameId) ?? { last: 0, timer: null }
    const wait = Math.max(0, 1000 - (now - state.last))
    if (wait === 0) {
        if (state.timer) clearTimeout(state.timer)
        spectatorCountDirty.set(gameId, { last: now, timer: null })
        emitSpectatorsUpdateNow(io, gameId)
        return
    }
    if (state.timer) return
    state.timer = setTimeout(() => {
        spectatorCountDirty.delete(gameId)
        emitSpectatorsUpdateNow(io, gameId)
        const s = spectatorCountDirty.get(gameId)
        if (s) s.last = Date.now()
        else spectatorCountDirty.set(gameId, { last: Date.now(), timer: null })
    }, wait)
    state.timer.unref?.()
    spectatorCountDirty.set(gameId, state)
}

const broadcastLiveGamesNow = (io) => {
    const payload = { games: buildLiveGames() }
    for (const socketId of [...liveListSockets]) {
        const socket = io.sockets.sockets.get(socketId)
        if (!socket) {
            liveListSockets.delete(socketId)
            continue
        }
        socket.emit('live-games', payload)
    }
}

const scheduleLiveGamesBroadcast = (io) => {
    const now = Date.now()
    const wait = Math.max(0, 1000 - (now - liveDirtyAt.last))
    if (wait === 0) {
        if (liveDirtyAt.timer) clearTimeout(liveDirtyAt.timer)
        liveDirtyAt.timer = null
        liveDirtyAt.last = now
        broadcastLiveGamesNow(io)
        return
    }
    if (liveDirtyAt.timer) return
    liveDirtyAt.timer = setTimeout(() => {
        liveDirtyAt.timer = null
        liveDirtyAt.last = Date.now()
        broadcastLiveGamesNow(io)
    }, wait)
    liveDirtyAt.timer.unref?.()
}
const otherColor = (color) => (color === 'white' ? 'black' : 'white')

const emitError = (socket, code, message = ERROR_MESSAGES[code]) => {
    socket.emit('game-error', { code, message })
}

const playerColor = (game, identityKey) => {
    if (game.white && playerIdentityKey(game.white) === identityKey) return 'white'
    if (game.black && playerIdentityKey(game.black) === identityKey) return 'black'
    return null
}

const playerFromSession = (session) => ({
    id: session.identity.id ?? null,
    nickname: session.identity.nickname,
    rank: session.identity.rank ?? null,
    isGuest: Boolean(session.identity.isGuest),
    identityKey: session.identityKey,
})

const isValidGameId = (value) => typeof value === 'string' && value.length > 0 && value.length <= 64

const isValidPath = (path) =>
    Array.isArray(path) &&
    path.length >= 2 &&
    path.length <= 32 &&
    path.every((square) => Number.isInteger(square) && square >= 1 && square <= 32)

const isObject = (value) => Boolean(value) && typeof value === 'object' && !Array.isArray(value)

const rateLimited = (socket, action) => {
    if (action === 'get-games') return false
    const limits = RATE_LIMITS[action]
    if (!limits) return false
    if (consume(socket.id, action, limits)) return false
    emitError(socket, 'rate_limited')
    return true
}

const joinGameRoom = (io, socket, game, color) => {
    socket.join(roomFor(game.id))
    socket.data = { ...(socket.data ?? {}), gameId: game.id, color }
}

const addPlayerSocketsToRoom = (io, game) => {
    for (const player of [game.white, game.black]) {
        const identityKey = playerIdentityKey(player)
        if (!identityKey) continue
        for (const socketId of socketsFor(identityKey)) {
            io.sockets.sockets.get(socketId)?.join(roomFor(game.id))
        }
    }
}

const emitSnapshotToSocket = (socket, game, color) => {
    socket.emit('game-change', { game: buildSnapshot(game, color) })
}

const emitSnapshot = (io, game) => {
    const room = io.sockets.adapter.rooms.get(roomFor(game.id))
    if (!room) return

    for (const socketId of room) {
        const socket = io.sockets.sockets.get(socketId)
        if (!socket) continue
        const session = getSession(socketId)
        const color = session ? playerColor(game, session.identityKey) : null
        emitSnapshotToSocket(socket, game, color)
    }
}

const emitSpectatorSnapshot = (io, game) => {
    const room = io.sockets.adapter.rooms.get(spectatorRoomFor(game.id))
    if (!room) return
    const snapshot = buildSnapshot(game, null, { spectator: true })
    for (const socketId of room) {
        const socket = io.sockets.sockets.get(socketId)
        if (socket) socket.emit('game-change', { game: snapshot })
    }
}

const broadcastGame = (io, game) => {
    addPlayerSocketsToRoom(io, game)
    emitSnapshot(io, game)
    emitSpectatorSnapshot(io, game)
}

export const sendGames = (io) => {
    for (const [socketId, socket] of io.sockets.sockets) {
        const session = getSession(socketId)
        if (!session) continue
        const active = findActiveGameFor(session.identityKey)
        socket.emit('games', {
            games: buildLobbyGames(session.identityKey),
            activeGameId: active?.id ?? null,
        })
    }
}

const clearGraceTimer = (gameId, color) => {
    const key = `${gameId}:${color}`
    const timer = graceTimers.get(key)
    if (timer) clearTimeout(timer)
    graceTimers.delete(key)
}

const clearWaitingTimer = (gameId) => {
    const timer = waitingTimers.get(gameId)
    if (timer) clearTimeout(timer)
    waitingTimers.delete(gameId)
}

const clearDropTimer = (gameId) => {
    const timer = dropTimers.get(gameId)
    if (timer) clearTimeout(timer)
    dropTimers.delete(gameId)
}

const scheduleDrop = (io, game) => {
    clearDropTimer(game.id)
    const timer = setTimeout(() => {
        dropTimers.delete(game.id)
        removeGameSpectators(game.id)
        removeGame(game.id)
        sendGames(io)
        scheduleLiveGamesBroadcast(io)
    }, config.resultRetentionMs)
    timer.unref?.()
    dropTimers.set(game.id, timer)
}

export const announceGameOver = (io, game) => {
    if (!game || game.announced) return
    game.announced = true

    clearGraceTimer(game.id, 'white')
    clearGraceTimer(game.id, 'black')
    clearWaitingTimer(game.id)
    clearBotTimer(game.id)

    broadcastGame(io, game)

    const overPayload = {
        gameId: game.id,
        winner: game.winner ?? null,
        reason: game.endReason ?? null,
    }
    if (game.type === 'ranked') {
        overPayload.settlement = 'pending'
        // Durable enqueue happens before we rely on the worker. The journal was
        // written when the game started; enqueueRankedFinish removes it only
        // after the outbox record is fsynced to disk.
        void enqueueRankedFinish(game)
            .then(() => flushOutbox())
            .catch((error) => {
                console.error(`[Ranked] Failed to enqueue finish for ${game.id}: ${error.message}`)
            })
    }
    if (game.type === 'tournament') {
        overPayload.settlement = 'pending'
    }

    io.to(roomFor(game.id)).emit('game-over', overPayload)
    io.to(spectatorRoomFor(game.id)).emit('game-over', overPayload)

    if (game.type === 'tournament') {
        // Same durable path as ranked: journal -> outbox -> API, with the real
        // settlement emitted to both players once the API confirms the finish.
        void enqueueTournamentFinish(game)
            .then(() => flushOutbox())
            .catch((error) => {
                console.error(`[Tournament] Failed to enqueue finish for ${game.id}: ${error.message}`)
            })
    } else if (game.type !== 'ranked') {
        void persistGameFinish(game)
    }

    scheduleDrop(io, game)
    sendGames(io)
    scheduleLiveGamesBroadcast(io)
}

const runBotTurn = (io, gameId) => {
    botTimers.delete(gameId)
    const game = getGame(gameId)
    if (!game || game.status !== 'playing' || !isBotGame(game)) return

    const botColor = game.turn
    const bot = game[botColor]
    if (!bot?.isBot) return

    const path = chooseMove(game, bot.botLevel ?? game.botLevel ?? 1)
    if (!path) {
        // No legal moves - should be handled by rules as blocked, but be safe.
        endGame(game, { winner: otherColor(botColor), reason: 'blocked' })
        announceGameOver(io, game)
        return
    }

    const result = playMove(game, path)
    if (!result.ok) {
        // Should not happen (bot only plays legal moves). Log and stop.
        console.error(`[Bot] Illegal bot move in game ${gameId}: ${result.code}`)
        return
    }

    game.drawOffer = null

    if (game.status === 'ended') {
        announceGameOver(io, game)
    } else {
        broadcastGame(io, game)
        scheduleBotIfNeeded(io, game)
    }
}

const scheduleBotMove = (io, game) => {
    if (!game || game.status !== 'playing' || !isBotGame(game)) return
    const bot = game[game.turn]
    if (!bot?.isBot) return
    clearBotTimer(game.id)
    const delay = botDelayMs()
    const timer = setTimeout(() => runBotTurn(io, game.id), delay)
    timer.unref?.()
    botTimers.set(game.id, timer)
}

const runBotDrawResponse = (io, gameId) => {
    botTimers.delete(gameId)
    const game = getGame(gameId)
    if (!game || game.status !== 'playing' || !isBotGame(game) || !game.drawOffer) return

    const offer = game.drawOffer
    const responderColor = otherColor(offer.color)
    const responder = game[responderColor]
    if (!responder?.isBot) return

    // Accept if the draw policy allows it; otherwise decline.
    const accepted = canOfferDraw(game) && drawPolicyAllows(game)
    game.drawOffer = null
    if (accepted) {
        endGame(game, { winner: null, reason: 'draw_agreed' })
        announceGameOver(io, game)
        return
    }

    emitToPlayer(io, game, offer.color, 'draw-declined', { gameId: game.id })
    broadcastGame(io, game)
    scheduleBotIfNeeded(io, game)
}

const scheduleBotDrawResponse = (io, game) => {
    if (!game || game.status !== 'playing' || !isBotGame(game) || !game.drawOffer) return
    const responder = game[otherColor(game.drawOffer.color)]
    if (!responder?.isBot) return
    clearBotTimer(game.id)
    const delay = botDelayMs()
    const timer = setTimeout(() => runBotDrawResponse(io, game.id), delay)
    timer.unref?.()
    botTimers.set(game.id, timer)
}

const scheduleBotIfNeeded = (io, game) => {
    if (!game || game.status !== 'playing' || !isBotGame(game)) return
    if (game.drawOffer) {
        const responder = game[otherColor(game.drawOffer.color)]
        if (responder?.isBot) {
            scheduleBotDrawResponse(io, game)
            return
        }
    }
    const current = game[game.turn]
    if (current?.isBot) scheduleBotMove(io, game)
}

/**
 * Called from the clock timer registered in server.js. The state module has
 * already ended the game by timeout; this only announces and persists it.
 */
export const handleGameTimeout = (io, game) => {
    if (game?.status === 'ended') announceGameOver(io, game)
}

const expireGrace = (io, gameId, color) => {
    clearGraceTimer(gameId, color)
    const game = getGame(gameId)
    if (!game || game.status !== 'playing') return

    const player = game[color]
    if (player?.identityKey && isIdentityConnected(player.identityKey)) return

    const opponentColor = otherColor(color)
    const opponent = game[opponentColor]
    // Bot opponents are always "present" - they never disconnect.
    const opponentConnected = opponent?.isBot
        ? true
        : opponent?.identityKey
            ? isIdentityConnected(opponent.identityKey)
            : false

    if (opponent && !opponentConnected) {
        endGame(game, { winner: null, reason: 'abandoned' })
    } else {
        endGame(game, { winner: opponentColor, reason: 'abandoned' })
    }

    announceGameOver(io, game)
}

const scheduleWaitingRemoval = (io, game) => {
    clearWaitingTimer(game.id)
    const graceMs = Math.max(0, getSettings().reconnectGraceSeconds * 1000)
    const timer = setTimeout(() => {
        waitingTimers.delete(game.id)
        const current = getGame(game.id)
        if (current?.status !== 'waiting') return
        removeGame(game.id)
        sendGames(io)
    }, graceMs)
    timer.unref?.()
    waitingTimers.set(game.id, timer)
}

/**
 * The last socket of an identity disappeared. Mark the player disconnected,
 * emit the grace notice and start the abandonment timer. Waiting games of the
 * creator are removed after the same grace period.
 */
export const handleIdentityGone = (io, session) => {
    if (!session?.identityKey) return
    const game = findActiveGameFor(session.identityKey)
    if (!game) return

    if (game.status === 'waiting' && game.creator?.identityKey === session.identityKey) {
        scheduleWaitingRemoval(io, game)
        return
    }

    if (game.status !== 'playing') return

    const color = playerColor(game, session.identityKey)
    if (!color || isIdentityConnected(session.identityKey)) return

    const graceSeconds = getSettings().reconnectGraceSeconds
    io.to(roomFor(game.id)).emit('player-disconnected', {
        gameId: game.id,
        color,
        graceSeconds,
    })
    io.to(spectatorRoomFor(game.id)).emit('player-disconnected', {
        gameId: game.id,
        color,
        graceSeconds,
    })
    broadcastGame(io, game)

    clearGraceTimer(game.id, color)
    const timer = setTimeout(
        () => expireGrace(io, game.id, color),
        Math.max(0, graceSeconds * 1000),
    )
    timer.unref?.()
    graceTimers.set(`${game.id}:${color}`, timer)
}

const markReconnected = (io, game, color) => {
    const key = `${game.id}:${color}`
    const timer = graceTimers.get(key)
    if (!timer) return false
    clearTimeout(timer)
    graceTimers.delete(key)
    io.to(roomFor(game.id)).emit('player-reconnected', { gameId: game.id, color })
    io.to(spectatorRoomFor(game.id)).emit('player-reconnected', { gameId: game.id, color })
    return true
}

/**
 * Reattach a freshly joined socket to its active game, if any. Used by join and
 * rejoin-game so a reload resumes the same seat.
 */
export const resumeGameForSession = (io, socket, identityKey) => {
    const game = findActiveGameFor(identityKey)
    if (!game) return null

    const color = playerColor(game, identityKey)
    if (!color) return null

    if (game.status === 'waiting') clearWaitingTimer(game.id)

    joinGameRoom(io, socket, game, color)
    markReconnected(io, game, color)
    broadcastGame(io, game)
    scheduleBotIfNeeded(io, game)
    return game
}

const emitToPlayer = (io, game, color, event, payload) => {
    const player = game[color]
    const identityKey = playerIdentityKey(player)
    if (!identityKey) return
    for (const socketId of socketsFor(identityKey)) {
        io.sockets.sockets.get(socketId)?.emit(event, payload)
    }
}

const requireSession = (socket) => {
    const session = getSession(socket.id)
    if (!session) emitError(socket, 'not_joined')
    return session
}

export const handleGameEvents = (io, socket) => {
    socket.on('get-games', () => {
        const session = getSession(socket.id)
        if (!session) return
        const active = findActiveGameFor(session.identityKey)
        socket.emit('games', {
            games: buildLobbyGames(session.identityKey),
            activeGameId: active?.id ?? null,
        })
    })

    socket.on('create-game', (payload = {}) => {
        const session = requireSession(socket)
        if (!session) return
        if (rateLimited(socket, 'create-game')) return

        const data = isObject(payload) ? payload : {}
        const requestedColor = data.color ?? 'white'
        const clockSeconds = data.clockSeconds
        const isPublic = data.isPublic

        if (!['white', 'black', 'random'].includes(requestedColor)) {
            return emitError(socket, 'invalid_payload')
        }
        if (
            clockSeconds !== undefined &&
            (!Number.isInteger(clockSeconds) || clockSeconds < 60 || clockSeconds > 3600)
        ) {
            return emitError(socket, 'invalid_payload')
        }
        if (isPublic !== undefined && typeof isPublic !== 'boolean') {
            return emitError(socket, 'invalid_payload')
        }
        if (findActiveGameFor(session.identityKey)) {
            return emitError(socket, 'already_in_game')
        }
        if (isRankedQueued(session.identityKey)) {
            return emitError(socket, 'already_in_game')
        }

        const color =
            requestedColor === 'random'
                ? Math.random() < 0.5
                    ? 'white'
                    : 'black'
                : requestedColor
        const seconds = clockSeconds ?? getSettings().gameClockSeconds

        try {
            const game = buildGame(playerFromSession(session), {
                color,
                clockMs: Math.max(1, Math.round(seconds * 1000)),
                isPublic: isPublic !== false,
            })
            joinGameRoom(io, socket, game, color)
            broadcastGame(io, game)
            sendGames(io)
        } catch (error) {
            console.error(`[Game] Could not create game: ${error.message}`)
            emitError(socket, 'internal_error')
        }
    })

    socket.on('create-bot-game', (payload = {}) => {
        const session = requireSession(socket)
        if (!session) return
        if (rateLimited(socket, 'create-bot-game')) return

        const data = isObject(payload) ? payload : {}
        const level = data.level
        const requestedColor = data.color ?? 'white'
        const clockSeconds = data.clockSeconds
        const isPublic = data.isPublic

        if (level !== 1 && level !== 2) {
            return emitError(socket, 'invalid_payload')
        }
        if (!['white', 'black', 'random'].includes(requestedColor)) {
            return emitError(socket, 'invalid_payload')
        }
        if (
            clockSeconds !== undefined &&
            (!Number.isInteger(clockSeconds) || clockSeconds < 60 || clockSeconds > 3600)
        ) {
            return emitError(socket, 'invalid_payload')
        }
        if (isPublic !== undefined && typeof isPublic !== 'boolean') {
            return emitError(socket, 'invalid_payload')
        }
        if (findActiveGameFor(session.identityKey)) {
            return emitError(socket, 'already_in_game')
        }
        if (isRankedQueued(session.identityKey)) {
            return emitError(socket, 'already_in_game')
        }
        if (activeBotGameCount() >= config.maxBotGames) {
            return emitError(socket, 'server_busy')
        }

        const humanColor =
            requestedColor === 'random'
                ? Math.random() < 0.5
                    ? 'white'
                    : 'black'
                : requestedColor
        const seconds = clockSeconds ?? getSettings().gameClockSeconds
        const bot = {
            id: null,
            nickname: botNickname(level),
            rank: null,
            isGuest: false,
            identityKey: null,
            isBot: true,
            botLevel: level,
        }

        try {
            const game = createBotGame(playerFromSession(session), bot, {
                humanColor,
                clockMs: Math.max(1, Math.round(seconds * 1000)),
                isPublic: isPublic !== false,
            })
            joinGameRoom(io, socket, game, humanColor)
            broadcastGame(io, game)
            persistGameStart(game)
            sendGames(io)
            scheduleLiveGamesBroadcast(io)
            scheduleBotIfNeeded(io, game)
        } catch (error) {
            console.error(`[Game] Could not create bot game: ${error.message}`)
            emitError(socket, 'internal_error')
        }
    })

    socket.on('cancel-game', (payload = {}) => {
        const session = requireSession(socket)
        if (!session) return

        const data = isObject(payload) ? payload : {}
        if (!isValidGameId(data.gameId)) return emitError(socket, 'invalid_payload')

        const game = getGame(data.gameId)
        if (!game) return emitError(socket, 'game_not_found')
        if (game.type === 'ranked') return emitError(socket, 'ranked_cannot_cancel')
        if (game.status !== 'waiting') return emitError(socket, 'game_not_available')
        if (game.creator?.identityKey !== session.identityKey) {
            return emitError(socket, 'not_a_player')
        }

        clearWaitingTimer(game.id)
        removeGame(game.id)
        socket.leave(roomFor(game.id))
        sendGames(io)
    })

    socket.on('join-game', (payload = {}) => {
        const session = requireSession(socket)
        if (!session) return
        if (rateLimited(socket, 'join-game')) return

        const data = isObject(payload) ? payload : {}
        if (!isValidGameId(data.gameId)) return emitError(socket, 'invalid_payload')

        const game = getGame(data.gameId)
        if (!game) return emitError(socket, 'game_not_found')
        if (game.status === 'ended') return emitError(socket, 'game_over')
        if (game.status !== 'waiting') return emitError(socket, 'game_not_available')
        if (playerColor(game, session.identityKey)) return emitError(socket, 'own_game')
        if (findActiveGameFor(session.identityKey)) {
            return emitError(socket, 'already_in_game')
        }
        if (isRankedQueued(session.identityKey)) {
            return emitError(socket, 'already_in_game')
        }

        const joined = joinGame(game.id, playerFromSession(session))
        if (!joined) return emitError(socket, 'game_not_available')

        clearWaitingTimer(game.id)
        joinGameRoom(io, socket, game, playerColor(game, session.identityKey))
        broadcastGame(io, game)
        persistGameStart(game)
        sendGames(io)
        scheduleLiveGamesBroadcast(io)
    })

    socket.on('rejoin-game', (payload = {}) => {
        const session = requireSession(socket)
        if (!session) return
        if (rateLimited(socket, 'rejoin-game')) return

        const data = isObject(payload) ? payload : {}
        if (!isValidGameId(data.gameId)) return emitError(socket, 'invalid_payload')

        const game = getGame(data.gameId)
        if (!game) return emitError(socket, 'game_not_found')

        const color = playerColor(game, session.identityKey)
        if (!color) return emitError(socket, 'not_a_player')

        joinGameRoom(io, socket, game, color)
        if (game.status === 'playing') {
            markReconnected(io, game, color)
            broadcastGame(io, game)
            scheduleBotIfNeeded(io, game)
        } else {
            emitSnapshotToSocket(socket, game, color)
        }
    })

    socket.on('make-move', (payload = {}) => {
        const session = requireSession(socket)
        if (!session) return
        if (rateLimited(socket, 'make-move')) return

        const data = isObject(payload) ? payload : {}
        if (!isValidGameId(data.gameId) || !isValidPath(data.path)) {
            return emitError(socket, 'invalid_payload')
        }

        const game = getGame(data.gameId)
        if (!game) return emitError(socket, 'game_not_found')

        const color = playerColor(game, session.identityKey)
        if (!color) return emitError(socket, 'not_a_player')
        if (game.status === 'ended') return emitError(socket, 'game_over')
        if (game.status !== 'playing') return emitError(socket, 'game_not_started')
        if (game.turn !== color) return emitError(socket, 'not_your_turn')

        const result = playMove(game, data.path)
        if (!result.ok) return emitError(socket, result.code)

        game.drawOffer = null

        if (game.status === 'ended') {
            announceGameOver(io, game)
        } else {
            broadcastGame(io, game)
            scheduleBotIfNeeded(io, game)
        }
    })

    socket.on('resign', (payload = {}) => {
        const session = requireSession(socket)
        if (!session) return
        if (rateLimited(socket, 'resign')) return

        const data = isObject(payload) ? payload : {}
        if (!isValidGameId(data.gameId)) return emitError(socket, 'invalid_payload')

        const game = getGame(data.gameId)
        if (!game) return emitError(socket, 'game_not_found')
        const color = playerColor(game, session.identityKey)
        if (!color) return emitError(socket, 'not_a_player')
        if (game.status === 'ended') return emitError(socket, 'game_over')
        if (game.status !== 'playing') return emitError(socket, 'game_not_started')

        endGame(game, { winner: otherColor(color), reason: 'resigned' })
        announceGameOver(io, game)
    })

    socket.on('offer-draw', (payload = {}) => {
        const session = requireSession(socket)
        if (!session) return
        if (rateLimited(socket, 'offer-draw')) return

        const data = isObject(payload) ? payload : {}
        if (!isValidGameId(data.gameId)) return emitError(socket, 'invalid_payload')

        const game = getGame(data.gameId)
        if (!game) return emitError(socket, 'game_not_found')
        const color = playerColor(game, session.identityKey)
        if (!color) return emitError(socket, 'not_a_player')
        if (game.status === 'ended') return emitError(socket, 'game_over')
        if (game.status !== 'playing') return emitError(socket, 'game_not_started')
        if (game.type === 'tournament') return emitError(socket, 'draw_not_allowed')
        if (game.drawOffer) return emitError(socket, 'draw_offer_pending')
        if (!canOfferDraw(game) || !drawPolicyAllows(game)) {
            return emitError(socket, 'draw_not_allowed')
        }
        if (Date.now() - (game.drawCooldowns[color] ?? 0) < config.drawOfferCooldownMs) {
            return emitError(socket, 'draw_not_allowed')
        }

        game.drawOffer = { color, offeredAt: Date.now() }
        game.drawCooldowns[color] = Date.now()
        emitToPlayer(io, game, otherColor(color), 'draw-offered', {
            gameId: game.id,
            color,
        })
        broadcastGame(io, game)
        scheduleBotIfNeeded(io, game)
    })

    socket.on('accept-draw', (payload = {}) => {
        const session = requireSession(socket)
        if (!session) return
        if (rateLimited(socket, 'accept-draw')) return

        const data = isObject(payload) ? payload : {}
        if (!isValidGameId(data.gameId)) return emitError(socket, 'invalid_payload')

        const game = getGame(data.gameId)
        if (!game) return emitError(socket, 'game_not_found')
        const color = playerColor(game, session.identityKey)
        if (!color) return emitError(socket, 'not_a_player')
        if (game.status === 'ended') return emitError(socket, 'game_over')
        if (!game.drawOffer || game.drawOffer.color === color) {
            return emitError(socket, 'invalid_payload')
        }

        game.drawOffer = null
        endGame(game, { winner: null, reason: 'draw_agreed' })
        announceGameOver(io, game)
    })

    socket.on('decline-draw', (payload = {}) => {
        const session = requireSession(socket)
        if (!session) return
        if (rateLimited(socket, 'decline-draw')) return

        const data = isObject(payload) ? payload : {}
        if (!isValidGameId(data.gameId)) return emitError(socket, 'invalid_payload')

        const game = getGame(data.gameId)
        if (!game) return emitError(socket, 'game_not_found')
        const color = playerColor(game, session.identityKey)
        if (!color) return emitError(socket, 'not_a_player')
        if (game.status === 'ended') return emitError(socket, 'game_over')
        if (!game.drawOffer || game.drawOffer.color === color) {
            return emitError(socket, 'invalid_payload')
        }

        const offerer = game.drawOffer.color
        game.drawOffer = null
        emitToPlayer(io, game, offerer, 'draw-declined', { gameId: game.id })
        broadcastGame(io, game)
    })

    socket.on('get-live-games', () => {
        const session = requireSession(socket)
        if (!session) return
        if (rateLimited(socket, 'get-live-games')) return
        liveListSockets.add(socket.id)
        socket.emit('live-games', { games: buildLiveGames() })
    })

    socket.on('stop-live-games', () => {
        const session = getSession(socket.id)
        if (!session) return
        liveListSockets.delete(socket.id)
    })

    socket.on('watch-game', (payload = {}) => {
        const session = requireSession(socket)
        if (!session) return
        if (rateLimited(socket, 'watch-game')) return

        const data = isObject(payload) ? payload : {}
        if (!isValidGameId(data.gameId)) return emitError(socket, 'invalid_payload')

        const game = getGame(data.gameId)
        if (!game) return emitError(socket, 'game_not_found')

        // Private games are not revealable.
        if (game.isPublic === false) return emitError(socket, 'game_not_found')

        // Starting ranked games are not watchable yet.
        if (game.status === 'starting') return emitError(socket, 'game_not_found')

        const color = playerColor(game, session.identityKey)
        if (color) return emitError(socket, 'already_player')

        // Finished games are watchable only while still in memory.
        if (game.status !== 'playing' && game.status !== 'ended') {
            return emitError(socket, 'game_not_found')
        }

        // Reconnect/refresh: replace this socket's spectator entry.
        if (isWatching(game.id, session.identityKey)) {
            // ensure this socket is in room and has mapping
            clearSpectatorDropTimer(game.id, socket.id)
            watchGameState(game.id, session.identityKey, socket.id, {
                maxPerGame: config.maxSpectatorsPerGame,
                maxPerIdentity: config.maxWatchingPerIdentity,
            })
            socket.join(spectatorRoomFor(game.id))
            socket.emit('game-change', { game: buildSnapshot(game, null, { spectator: true }) })
            emitSpectatorsUpdateNow(io, game.id)
            return
        }

        const result = watchGameState(game.id, session.identityKey, socket.id, {
            maxPerGame: config.maxSpectatorsPerGame,
            maxPerIdentity: config.maxWatchingPerIdentity,
        })
        if (!result.ok) return emitError(socket, result.code)

        socket.join(spectatorRoomFor(game.id))
        socket.emit('game-change', { game: buildSnapshot(game, null, { spectator: true }) })
        scheduleSpectatorsUpdate(io, game.id)
        scheduleLiveGamesBroadcast(io)
    })

    socket.on('unwatch-game', (payload = {}) => {
        const session = requireSession(socket)
        if (!session) return
        if (rateLimited(socket, 'unwatch-game')) return

        const data = isObject(payload) ? payload : {}
        if (!isValidGameId(data.gameId)) return emitError(socket, 'invalid_payload')

        clearSpectatorDropTimer(data.gameId, socket.id)
        const result = unwatchGame(data.gameId, session.identityKey, socket.id)
        socket.leave(spectatorRoomFor(data.gameId))
        if (result.changed) {
            scheduleSpectatorsUpdate(io, data.gameId)
            scheduleLiveGamesBroadcast(io)
        }
    })
}

export const handleSpectatorDisconnect = (io, socket, session) => {
    liveListSockets.delete(socket.id)

    const gameIds = listWatchedGameIds(socket.id)
    for (const gameId of gameIds) {
        clearSpectatorDropTimer(gameId, socket.id)
        const timer = setTimeout(() => {
            spectatorDropTimers.delete(`${gameId}:${socket.id}`)
            const result = unwatchGame(gameId, session.identityKey, socket.id)
            const s = io.sockets.sockets.get(socket.id)
            if (s) s.leave(spectatorRoomFor(gameId))
            if (result.changed) {
                scheduleSpectatorsUpdate(io, gameId)
                scheduleLiveGamesBroadcast(io)
            }
        }, 1500)
        timer.unref?.()
        spectatorDropTimers.set(`${gameId}:${socket.id}`, timer)
    }
}

export const notifyLiveGamesChanged = (io) => {
    scheduleLiveGamesBroadcast(io)
}

export const shutdownGameState = () => {
    for (const timer of graceTimers.values()) clearTimeout(timer)
    for (const timer of waitingTimers.values()) clearTimeout(timer)
    for (const timer of dropTimers.values()) clearTimeout(timer)
    for (const timer of botTimers.values()) clearTimeout(timer)
    for (const timer of spectatorDropTimers.values()) clearTimeout(timer)
    for (const state of spectatorCountDirty.values()) {
        if (state?.timer) clearTimeout(state.timer)
    }
    if (liveDirtyAt.timer) clearTimeout(liveDirtyAt.timer)
    graceTimers.clear()
    waitingTimers.clear()
    dropTimers.clear()
    botTimers.clear()
    spectatorDropTimers.clear()
    spectatorCountDirty.clear()
    liveListSockets.clear()
    liveDirtyAt.timer = null
    liveDirtyAt.last = 0
}
