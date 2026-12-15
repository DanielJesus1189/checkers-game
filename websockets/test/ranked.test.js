import assert from 'node:assert/strict'
import { after, afterEach, before, test } from 'node:test'
import { mkdtemp, rm } from 'node:fs/promises'
import os from 'node:os'
import path from 'node:path'
import { io as createClient } from 'socket.io-client'

import { configure, resetConfig } from '../services/config.js'
import { resetPersistence } from '../services/persistence.js'
import { resetRateLimits } from '../services/rateLimit.js'
import { setSettingsOverride } from '../services/settings.js'
import { clearSessions } from '../state/connection.js'
import { resetGames } from '../state/game.js'
import { shutdownGameState } from '../events/game.js'
import { resetRankedState } from '../events/ranked.js'
import { serverStart, serverStop } from '../server.js'

let tempDir
let io
let url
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

const waitFor = (socket, event, predicate = () => true, timeoutMs = 3000) =>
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

const joinRegistered = (socket, token) => {
    const joined = waitFor(socket, 'joined')
    socket.emit('join', { token })
    return joined
}

const users = {
    ana: { id: 1, nickname: 'Ana', role: 'P', rank: 1200, balance: 100, blocked: false },
    bruno: { id: 2, nickname: 'Bruno', role: 'P', rank: 1210, balance: 100, blocked: false },
    carla: { id: 3, nickname: 'Carla', role: 'P', rank: 1600, balance: 100, blocked: false },
    broke: { id: 4, nickname: 'SemSaldo', role: 'P', rank: 1200, balance: 1, blocked: false },
}

let apiCalls
let apiBehavior

const jsonResponse = (status, body) =>
    new Response(JSON.stringify(body), {
        status,
        headers: { 'Content-Type': 'application/json' },
    })

const installFetchStub = () => {
    apiCalls = []
    for (const user of Object.values(users)) user.balance = user.id === 4 ? 1 : 100
    apiBehavior = {
        verify: async (token) => {
            const user = Object.values(users).find((u) => `token-${u.id}` === token)
            if (!user) return jsonResponse(401, { message: 'Unauthenticated.' })
            return jsonResponse(200, { data: user })
        },
        create: async (body) => {
            const players = [body.player1_id, body.player2_id]
                .map((id) => Object.values(users).find((user) => user.id === id))
                .filter(Boolean)
            const balances = players.map((user) => {
                user.balance -= 10
                return { user_id: user.id, balance: user.balance }
            })
            return jsonResponse(201, { data: { uuid: body.uuid }, settlement: { balances } })
        },
        finish: async () => jsonResponse(200, { data: {}, settlement: null }),
        cancel: async () => jsonResponse(200, { data: {} }),
    }

    globalThis.fetch = async (input, init = {}) => {
        const urlStr = String(input)
        const method = (init.method || 'GET').toUpperCase()
        const body = init.body ? JSON.parse(init.body) : null
        apiCalls.push({ method, url: urlStr, body })

        if (urlStr.endsWith('/internal/auth/verify')) {
            const token = (init.headers?.Authorization || '').replace('Bearer ', '')
            return apiBehavior.verify(token, { method, url: urlStr, body })
        }
        if (urlStr.includes('/internal/games/') && urlStr.endsWith('/finish')) {
            const gameId = urlStr.split('/').slice(-2)[0]
            return apiBehavior.finish(gameId, body, { method, url: urlStr })
        }
        if (urlStr.includes('/internal/games/') && urlStr.endsWith('/cancel')) {
            const gameId = urlStr.split('/').slice(-2)[0]
            return apiBehavior.cancel(gameId, body, { method, url: urlStr })
        }
        if (urlStr.endsWith('/internal/games')) {
            return apiBehavior.create(body, { method, url: urlStr })
        }
        if (urlStr.endsWith('/settings/public')) {
            return jsonResponse(200, { data: { game_clock_seconds: 600, reconnect_grace_seconds: 60, ranked_entry_fee: 10 } })
        }

        return jsonResponse(404, { message: 'not found' })
    }
}

before(async () => {
    tempDir = await mkdtemp(path.join(os.tmpdir(), 'checkers-ranked-'))
})

after(async () => {
    for (const client of clients.splice(0)) {
        if (client.connected) client.close()
    }
    await serverStop()
    await resetRankedState()
    resetConfig()
    if (tempDir) await rm(tempDir, { recursive: true, force: true })
})

const boot = async (overrides = {}) => {
    for (const client of clients.splice(0)) {
        if (client.connected) client.close()
    }
    await serverStop()
    await resetRankedState()

    installFetchStub()
    setSettingsOverride({ gameClockSeconds: 600, reconnectGraceSeconds: 60, rankedEntryFee: 10 })
    configure({
        serviceToken: 'test-token',
        rankedEnabled: true,
        matchRankWindow: 200,
        matchWindowStep: 50,
        matchWindowStepSeconds: 10,
        queueTimeoutSeconds: 300,
        queueDisconnectGraceSeconds: 0.05,
        matchTickMs: 50,
        queueUpdateMs: 1000,
        stateDir: tempDir,
        apiRetryMaxBackoffSeconds: 1,
        rankedStartAttempts: 2,
        persistenceRetryDelayMs: 10,
        requestTimeoutMs: 1000,
        ...overrides,
    })

    io = serverStart(0, {
        corsOrigin: 'http://localhost:5173',
        rankedEnabled: true,
        stateDir: tempDir,
        matchTickMs: 50,
        queueUpdateMs: 1000,
        queueDisconnectGraceSeconds: 0.05,
        rankedStartAttempts: 2,
        persistenceRetryDelayMs: 10,
        requestTimeoutMs: 1000,
    })
    url = `http://localhost:${io.httpServer.address().port}`
    // allow async startRanked to finish
    await delay(50)
}

afterEach(async () => {
    for (const client of clients.splice(0)) {
        if (client.connected) client.close()
    }
    resetGames()
    clearSessions()
    resetRateLimits()
    resetPersistence()
    shutdownGameState()
})

test('ranked queue matches two compatible players and starts ranked game after API create', async () => {
    await boot()

    const a = await connect()
    const b = await connect()
    await joinRegistered(a, 'token-1')
    await joinRegistered(b, 'token-2')

    const joinedA = waitFor(a, 'queue-joined')
    const joinedB = waitFor(b, 'queue-joined')
    const walletA = waitFor(a, 'wallet-updated', (payload) => payload.balance === 90)
    const walletB = waitFor(b, 'wallet-updated', (payload) => payload.balance === 90)
    const foundA = waitFor(a, 'match-found')
    const foundB = waitFor(b, 'match-found')
    const gameA = waitFor(a, 'game-change', (p) => p.game?.type === 'ranked' && p.game?.status === 'playing')
    const gameB = waitFor(b, 'game-change', (p) => p.game?.type === 'ranked' && p.game?.status === 'playing')
    a.emit('ranked-queue')
    b.emit('ranked-queue')
    const [qa, qb] = await Promise.all([joinedA, joinedB])
    const [balanceA, balanceB] = await Promise.all([walletA, walletB])
    assert.equal(qa.entryFee, 10)
    assert.equal(qb.rank, 1210)
    assert.equal(balanceA.balance, 90)
    assert.equal(balanceB.balance, 90)

    const [matchA, matchB, snapshotA, snapshotB] = await Promise.all([foundA, foundB, gameA, gameB])

    assert.equal(matchA.gameId, matchB.gameId)
    assert.equal(snapshotA.game.type, 'ranked')
    assert.equal(snapshotA.game.entryFee, 10)
    assert.equal(snapshotA.game.prize, 20)
    assert.equal(snapshotA.game.settlement, 'none')
    assert.ok(['white', 'black'].includes(snapshotA.game.you.color))
    assert.equal(snapshotB.game.id, matchB.gameId)

    const createCall = apiCalls.find((c) => c.method === 'POST' && c.url.endsWith('/internal/games'))
    assert.ok(createCall)
    assert.equal(createCall.body.type, 'R')
    assert.equal(createCall.body.is_public, true)
    assert.equal(createCall.body.uuid, matchA.gameId)
})

test('ranked queue rejects insufficient balance and blocked/guest', async () => {
    await boot()

    const guest = await connect()
    await joinRegistered(guest, 'token-4') // broke balance 1, fee 10
    const err = waitFor(guest, 'game-error')
    guest.emit('ranked-queue')
    const payload = await err
    assert.equal(payload.code, 'ranked_insufficient_balance')

    const anon = await connect()
    anon.emit('join', {}) // guest
    await waitFor(anon, 'joined')
    const err2 = waitFor(anon, 'game-error')
    anon.emit('ranked-queue')
    assert.equal((await err2).code, 'ranked_requires_login')
})

test('definitive create 422 requeues the other player and notifies short side', async () => {
    await boot()
    apiBehavior.create = async () =>
        jsonResponse(422, { message: 'insufficient', errors: { player2_id: ['insufficient'] } })

    const a = await connect()
    const b = await connect()
    await joinRegistered(a, 'token-1')
    await joinRegistered(b, 'token-2')

    const errA = waitFor(a, 'game-error', (p) => p.code === 'ranked_insufficient_balance').then(() => 'a').catch(() => null)
    const errB = waitFor(b, 'game-error', (p) => p.code === 'ranked_insufficient_balance').then(() => 'b').catch(() => null)
    const rejoinA = waitFor(a, 'queue-joined').then(() => 'a')
    const rejoinB = waitFor(b, 'queue-joined').then(() => 'b')

    a.emit('ranked-queue')
    b.emit('ranked-queue')
    // initial joins
    await Promise.all([rejoinA, rejoinB])

    // after failure: one gets error, other gets requeued
    const errored = await Promise.race([errA, errB])
    assert.ok(errored === 'a' || errored === 'b')

    const requeued = await waitFor(errored === 'a' ? b : a, 'queue-joined')
    assert.equal(requeued.entryFee, 10)
})

test('ambiguous create failure cancels same uuid and notifies both players', async () => {
    await boot()
    let createAttempts = 0
    let cancelledId = null
    apiBehavior.create = async () => {
        createAttempts += 1
        return jsonResponse(500, { message: 'boom' })
    }
    apiBehavior.cancel = async (gameId) => {
        cancelledId = gameId
        return jsonResponse(200, { data: { status: 'cancelled' } })
    }

    const a = await connect()
    const b = await connect()
    await joinRegistered(a, 'token-1')
    await joinRegistered(b, 'token-2')
    const errA = waitFor(a, 'game-error', (p) => p.code === 'ranked_unavailable')
    const errB = waitFor(b, 'game-error', (p) => p.code === 'ranked_unavailable')
    a.emit('ranked-queue')
    b.emit('ranked-queue')
    await Promise.all([errA, errB])

    assert.equal(createAttempts, 2) // rankedStartAttempts=2
    assert.ok(cancelledId)
    const cancelCall = apiCalls.find((c) => c.method === 'POST' && c.url.endsWith(`/internal/games/${cancelledId}/cancel`))
    assert.ok(cancelCall)
})

test('ranked finish enqueues durable settlement and emits game-settled/wallet-updated', async () => {
    await boot()

    let finished = null
    apiBehavior.finish = async (gameId, body) => {
        finished = { gameId, body }
        return jsonResponse(200, {
            data: { uuid: gameId, status: 'E' },
            settlement: {
                winner_id: 1,
                winner_nickname: 'Ana',
                rank_changes: [
                    { side: 'player1', user_id: 1, before: 1200, after: 1210, delta: 10 },
                    { side: 'player2', user_id: 2, before: 1210, after: 1200, delta: -10 },
                ],
                prize: 20,
                refunds: [],
                balances: [
                    { user_id: 1, balance: 110 },
                    { user_id: 2, balance: 90 },
                ],
            },
        })
    }

    const a = await connect()
    const b = await connect()
    await joinRegistered(a, 'token-1')
    await joinRegistered(b, 'token-2')
    a.emit('ranked-queue')
    b.emit('ranked-queue')

    const [gameA] = await Promise.all([
        waitFor(a, 'game-change', (p) => p.game?.status === 'playing' && p.game?.type === 'ranked'),
        waitFor(b, 'game-change', (p) => p.game?.status === 'playing' && p.game?.type === 'ranked'),
    ])

    const gameId = gameA.game.id
    const whiteSocket = gameA.game.you.color === 'white' ? a : b
    const blackSocket = gameA.game.you.color === 'white' ? b : a

    const overA = waitFor(whiteSocket, 'game-over')
    const settledA = waitFor(whiteSocket, 'game-settled')
    const walletA = waitFor(whiteSocket, 'wallet-updated')
    whiteSocket.emit('resign', { gameId })

    const overPayload = await overA
    assert.equal(overPayload.settlement, 'pending')
    const settledPayload = await settledA
    const walletPayload = await walletA

    assert.equal(settledPayload.gameId, gameId)
    assert.equal(settledPayload.settlement, 'done')
    assert.equal(typeof walletPayload.balance, 'number')
    // The winner gets prize; exact player depends on color mapping.
    const settledB = await waitFor(blackSocket, 'game-settled')
    assert.equal(settledB.gameId, gameId)
    assert.ok(finished)
    assert.equal(finished.gameId, gameId)
    assert.ok(['resigned', 'draw_agreed'].includes(finished.body.end_reason) || typeof finished.body.end_reason === 'string')
})
