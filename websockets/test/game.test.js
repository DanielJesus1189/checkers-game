import assert from 'node:assert/strict'
import { after, afterEach, beforeEach, test } from 'node:test'
import { io as createClient } from 'socket.io-client'

import { configure } from '../services/config.js'
import { drawPolicyAllows } from '../services/gameView.js'
import { resetPersistence } from '../services/persistence.js'
import { resetRateLimits } from '../services/rateLimit.js'
import { setSettingsOverride } from '../services/settings.js'
import { clearSessions } from '../state/connection.js'
import { createGame, resetGames } from '../state/game.js'
import { shutdownGameState } from '../events/game.js'
import { serverStart, serverStop } from '../server.js'

const io = serverStart(0, {
    corsOrigin: 'http://localhost:5173',
    reconnectGraceSeconds: 0.15,
    resultRetentionMs: 400,
    drawOfferCooldownMs: 0,
    rankedEnabled: false,
})

const { port } = io.httpServer.address()
const url = `http://localhost:${port}`

const BASE_SETTINGS = { gameClockSeconds: 600, reconnectGraceSeconds: 0.15 }
setSettingsOverride(BASE_SETTINGS)

const clients = []
const delay = (ms) => new Promise((resolve) => setTimeout(resolve, ms))

const connect = async () => {
    const client = createClient(url, {
        transports: ['websocket'],
        forceNew: true,
        reconnection: false,
    })
    clients.push(client)
    await new Promise((resolve, reject) => {
        const timer = setTimeout(() => reject(new Error('connect timeout')), 3000)
        client.once('connect', () => {
            clearTimeout(timer)
            resolve()
        })
        client.once('connect_error', reject)
    })
    return client
}

const waitFor = (socket, event, predicate = () => true, timeoutMs = 2000) =>
    new Promise((resolve, reject) => {
        const timer = setTimeout(() => {
            socket.off(event, handler)
            reject(new Error(`timeout waiting for ${event}`))
        }, timeoutMs)
        const handler = (payload) => {
            if (!predicate(payload)) return
            clearTimeout(timer)
            socket.off(event, handler)
            resolve(payload)
        }
        socket.on(event, handler)
    })

const joinGuest = (socket, guestKey) => {
    const joined = waitFor(socket, 'joined')
    socket.emit('join', guestKey ? { guestKey } : {})
    return joined
}

const joinRegistered = (socket, token) => {
    const joined = waitFor(socket, 'joined')
    socket.emit('join', { token })
    return joined
}

const resetState = () => {
    resetGames()
    clearSessions()
    resetRateLimits()
    resetPersistence()
    shutdownGameState()
}

const startGame = async ({ clockSeconds } = {}) => {
    const white = await connect()
    const black = await connect()
    const whiteSession = await joinGuest(white)
    const blackSession = await joinGuest(black)

    const lobby = waitFor(white, 'games', (payload) => payload.games.length === 1)
    white.emit('create-game', { color: 'white', clockSeconds })
    const { games } = await lobby
    const gameId = games[0].id

    const whiteSnapshot = waitFor(
        white,
        'game-change',
        (payload) => payload.game.status === 'playing',
    )
    const blackSnapshot = waitFor(
        black,
        'game-change',
        (payload) => payload.game.status === 'playing',
    )
    black.emit('join-game', { gameId })
    const [whiteStart, blackStart] = await Promise.all([whiteSnapshot, blackSnapshot])

    return {
        gameId,
        white,
        black,
        whiteSession,
        blackSession,
        whiteStart: whiteStart.game,
        blackStart: blackStart.game,
    }
}

const boardWith = (whiteKings, blackKings, whitePawns = [], blackPawns = []) => {
    const board = Array.from({ length: 32 }, () => null)
    for (const square of whiteKings) board[square - 1] = { color: 'white', king: true }
    for (const square of blackKings) board[square - 1] = { color: 'black', king: true }
    for (const square of whitePawns) board[square - 1] = { color: 'white', king: false }
    for (const square of blackPawns) board[square - 1] = { color: 'black', king: false }
    return board
}

beforeEach(async () => {
    await delay(10)
    resetState()
})

afterEach(async () => {
    for (const client of clients.splice(0)) client.close()
    await delay(20)
    resetState()
    setSettingsOverride(BASE_SETTINGS)
    configure({ drawPolicy: 'fpd' })
})

after(async () => {
    await serverStop()
})

test('um convidado recebe uma chave de sessão gerada pelo servidor', async () => {
    const client = await connect()
    const joined = await joinGuest(client)

    assert.equal(joined.isGuest, true)
    assert.equal(joined.id, null)
    assert.match(joined.guestKey, /^[A-Za-z0-9_-]{16,64}$/)
    assert.equal(joined.nickname, `Convidado-${joined.guestKey.slice(-4).toUpperCase()}`)
    assert.equal(joined.activeGameId, null)
})

test('a mesma chave de convidado mantém a identidade entre ligações', async () => {
    const first = await connect()
    const session = await joinGuest(first)

    const second = await connect()
    const again = await joinGuest(second, session.guestKey)

    assert.equal(again.guestKey, session.guestKey)
    assert.equal(again.nickname, session.nickname)
})

test('criar e entrar num jogo casual atribui cores e inicia o relógio', async () => {
    const { whiteStart, blackStart, whiteSession, blackSession } = await startGame({
        clockSeconds: 300,
    })

    assert.equal(whiteStart.status, 'playing')
    assert.equal(whiteStart.players.white.nickname, whiteSession.nickname)
    assert.equal(whiteStart.players.black.nickname, blackSession.nickname)
    assert.equal(whiteStart.you.color, 'white')
    assert.equal(blackStart.you.color, 'black')
    assert.equal(whiteStart.turn, 'white')
    assert.ok(Array.isArray(whiteStart.legalMoves))
    assert.equal(blackStart.legalMoves, undefined)
    assert.equal(whiteStart.clocks.whiteMs, 300_000)
    assert.equal(whiteStart.moveNumber, 0)
})

test('só o jogador do turno recebe as jogadas legais e pode mover', async () => {
    const { gameId, white, black, whiteStart } = await startGame()

    const wrongTurn = waitFor(black, 'game-error')
    black.emit('make-move', { gameId, path: [9, 13] })
    assert.equal((await wrongTurn).code, 'not_your_turn')

    const firstPath = whiteStart.legalMoves[0]
    const afterWhite = waitFor(white, 'game-change', (payload) => payload.game.turn === 'black')
    const afterWhiteBlack = waitFor(
        black,
        'game-change',
        (payload) => payload.game.turn === 'black',
    )
    white.emit('make-move', { gameId, path: firstPath })

    const [whiteView, blackView] = await Promise.all([afterWhite, afterWhiteBlack])
    assert.equal(whiteView.game.moveNumber, 1)
    assert.equal(whiteView.game.history.length, 1)
    assert.deepEqual(whiteView.game.history[0].path, firstPath)
    assert.equal(whiteView.game.legalMoves, undefined)
    assert.ok(Array.isArray(blackView.game.legalMoves))
})

test('desistir termina o jogo a favor do adversário', async () => {
    const { gameId, white, black } = await startGame()

    const whiteOver = waitFor(white, 'game-over')
    const blackOver = waitFor(black, 'game-over')
    white.emit('resign', { gameId })

    const [first, second] = await Promise.all([whiteOver, blackOver])
    assert.equal(first.reason, 'resigned')
    assert.equal(first.winner, 'black')
    assert.deepEqual(first, second)
})

test('propor e aceitar empate termina com draw_agreed', async () => {
    configure({ drawPolicy: 'free' })
    const { gameId, white, black, whiteStart } = await startGame()

    const blackAfterWhite = waitFor(
        black,
        'game-change',
        (payload) => payload.game.turn === 'black',
    )
    white.emit('make-move', { gameId, path: whiteStart.legalMoves[0] })
    const blackView = (await blackAfterWhite).game

    const whiteAfterBlack = waitFor(
        white,
        'game-change',
        (payload) => payload.game.turn === 'white',
    )
    black.emit('make-move', { gameId, path: blackView.legalMoves[0] })
    await whiteAfterBlack

    const offered = waitFor(black, 'draw-offered')
    white.emit('offer-draw', { gameId })
    const offer = await offered
    assert.equal(offer.color, 'white')

    const whiteOver = waitFor(white, 'game-over')
    const blackOver = waitFor(black, 'game-over')
    black.emit('accept-draw', { gameId })

    const [first, second] = await Promise.all([whiteOver, blackOver])
    assert.equal(first.reason, 'draw_agreed')
    assert.equal(first.winner, null)
    assert.deepEqual(first, second)
})

test('a política fpd exige poucas peças e damas dos dois lados', () => {
    const drawish = createGame('white-player', {
        board: boardWith([1, 5, 9], [21, 25, 29], [13], [17]),
    })
    assert.equal(drawPolicyAllows(drawish), true)

    const crowded = createGame('white-player', {
        board: boardWith([1, 5, 9], [21, 25, 29], [13, 14], [17, 18]),
    })
    assert.equal(drawPolicyAllows(crowded), false)
})

test('a reconexão com a mesma chave recupera o lugar e o adversário é avisado', async () => {
    const { gameId, white, black, blackSession } = await startGame()

    const disconnected = waitFor(white, 'player-disconnected')
    black.close()
    const notice = await disconnected
    assert.equal(notice.color, 'black')
    assert.equal(notice.gameId, gameId)

    const reconnected = await connect()
    const rejoined = waitFor(reconnected, 'game-change', (payload) => payload.game.status === 'playing')
    const whiteBack = waitFor(white, 'player-reconnected')
    const session = await joinGuest(reconnected, blackSession.guestKey)

    assert.equal(session.activeGameId, gameId)
    const snapshot = await rejoined
    assert.equal(snapshot.game.you.color, 'black')
    assert.equal((await whiteBack).color, 'black')
})

test('vários separadores da mesma identidade não marcam o jogador como ausente', async () => {
    const { white, blackSession } = await startGame()
    const secondTab = await connect()
    await joinGuest(secondTab, blackSession.guestKey)

    let disconnected = false
    white.on('player-disconnected', () => {
        disconnected = true
    })

    secondTab.close()
    await delay(250)

    assert.equal(disconnected, false)
})

test('a expiração do período de graça abandona o jogo', async () => {
    const { white, black } = await startGame()

    const over = waitFor(white, 'game-over', (payload) => payload.reason === 'abandoned', 3000)
    black.close()

    const result = await over
    assert.equal(result.reason, 'abandoned')
    assert.equal(result.winner, 'white')
})

test('o relógio do jogador do turno termina o jogo por tempo', async () => {
    setSettingsOverride({ ...BASE_SETTINGS, gameClockSeconds: 0.3 })

    const white = await connect()
    const black = await connect()
    await joinGuest(white)
    await joinGuest(black)

    const lobby = waitFor(white, 'games', (payload) => payload.games.length === 1)
    white.emit('create-game', { color: 'white' })
    const { games } = await lobby

    const over = waitFor(white, 'game-over', (payload) => payload.reason === 'timeout', 3000)
    black.emit('join-game', { gameId: games[0].id })

    const result = await over
    assert.equal(result.reason, 'timeout')
    assert.equal(result.winner, 'black')
})

test('um token válido entra como registado e persiste o início do jogo', async () => {
    const calls = []
    const originalFetch = globalThis.fetch
    globalThis.fetch = async (input, init = {}) => {
        const target = String(input)
        calls.push({ url: target, method: init.method ?? 'GET' })
        if (target.includes('/internal/auth/verify')) {
            return {
                ok: true,
                status: 200,
                text: async () =>
                    JSON.stringify({
                        data: { id: 7, nickname: 'Ana', rank: 1200, blocked: false },
                    }),
            }
        }
        return {
            ok: true,
            status: 201,
            text: async () => JSON.stringify({ data: { id: 1 } }),
        }
    }

    try {
        const registered = await connect()
        const guest = await connect()
        const ana = await joinRegistered(registered, 'token-ana')
        await joinGuest(guest)

        assert.equal(ana.isGuest, false)
        assert.equal(ana.nickname, 'Ana')
        assert.equal(ana.guestKey, null)

        const lobby = waitFor(registered, 'games', (payload) => payload.games.length === 1)
        registered.emit('create-game', { color: 'white' })
        const { games } = await lobby

        const started = waitFor(
            registered,
            'game-change',
            (payload) => payload.game.status === 'playing',
        )
        guest.emit('join-game', { gameId: games[0].id })
        await started

        for (let attempt = 0; attempt < 20; attempt += 1) {
            if (calls.some((call) => call.method === 'POST')) return
            await delay(20)
        }
        assert.fail('the game start was not persisted')
    } finally {
        globalThis.fetch = originalFetch
    }
})

test('um token inválido ou bloqueado devolve auth-error sem entrar como convidado', async () => {
    const originalFetch = globalThis.fetch
    globalThis.fetch = async () => ({
        ok: false,
        status: 401,
        text: async () => JSON.stringify({ message: 'Unauthenticated.' }),
    })

    try {
        const client = await connect()
        const invalid = waitFor(client, 'auth-error')
        client.emit('join', { token: 'bad-token' })
        assert.equal((await invalid).code, 'invalid_token')
    } finally {
        globalThis.fetch = originalFetch
    }

    globalThis.fetch = async () => ({
        ok: false,
        status: 403,
        text: async () => JSON.stringify({ message: 'This account is blocked.' }),
    })

    try {
        const client = await connect()
        const blocked = waitFor(client, 'auth-error')
        client.emit('join', { token: 'blocked-token' })
        assert.equal((await blocked).code, 'blocked')
    } finally {
        globalThis.fetch = originalFetch
    }
})

test('uma falha de rede ao validar o token devolve internal_error', async () => {
    const originalFetch = globalThis.fetch
    globalThis.fetch = async () => {
        throw new TypeError('fetch failed')
    }

    try {
        const client = await connect()
        const failure = waitFor(client, 'auth-error')
        client.emit('join', { token: 'any-token' })
        assert.equal((await failure).code, 'internal_error')
    } finally {
        globalThis.fetch = originalFetch
    }
})
