import { randomUUID } from 'node:crypto'

import { verifyToken } from '../services/apiClient.js'
import { clearSocket } from '../services/rateLimit.js'
import {
    addSession,
    getSession,
    identityKeyForGuest,
    identityKeyForUser,
    publicIdentity,
    removeSession,
} from '../state/connection.js'
import { handleIdentityGone, handleSpectatorDisconnect, resumeGameForSession, sendGames } from './game.js'
import { handleRankedIdentityGone, handleRankedReconnect } from './ranked.js'
import { sendPendingMatchesForSocket } from './tournament.js'

const GUEST_KEY_PATTERN = /^[A-Za-z0-9_-]{16,64}$/

const AUTH_MESSAGES = {
    invalid_token: 'A sessão expirou. Inicia sessão novamente.',
    blocked: 'Esta conta está bloqueada.',
    internal_error: 'Não foi possível validar a sessão junto da API.',
}

const emitAuthError = (socket, code) => {
    socket.emit('auth-error', { code, message: AUTH_MESSAGES[code] })
}

/**
 * Only an explicit 401 means the token is invalid and a 403 means the account
 * is blocked. Network errors, timeouts and API failures say nothing about the
 * token, so they must not tell the user to sign in again.
 */
const authErrorCodeFor = (error) => {
    if (error?.status === 401) return 'invalid_token'
    if (error?.status === 403) return 'blocked'
    return 'internal_error'
}

const isObject = (value) => Boolean(value) && typeof value === 'object' && !Array.isArray(value)

const createGuestKey = () => randomUUID().replace(/-/g, '')

const guestKeyFrom = (value) =>
    typeof value === 'string' && GUEST_KEY_PATTERN.test(value) ? value : createGuestKey()

const guestIdentity = (guestKey) => ({
    id: null,
    nickname: `Convidado-${guestKey.slice(-4).toUpperCase()}`,
    rank: null,
    isGuest: true,
})

const registeredIdentity = (user) => ({
    id: user.id,
    nickname: user.nickname,
    rank: user.rank ?? null,
    isGuest: false,
})

/**
 * Remove the socket from every game room. Used when it leaves the game server
 * or changes identity, so a logged-out tab stops receiving game updates.
 */
const leaveGameRooms = (socket) => {
    for (const room of socket.rooms) {
        if (room.startsWith('game-')) socket.leave(room)
    }
}

/**
 * Drop a socket from the session registry. When it was the last socket of the
 * identity, the game layer starts the reconnection grace period.
 */
const releaseSocket = (io, socket) => {
    const session = removeSession(socket.id)
    if (!session) return

    socket.data = { ...(socket.data ?? {}), gameId: null, color: null }

    if (session.remaining === 0) {
        handleIdentityGone(io, session)
        handleRankedIdentityGone(io, session)
    }
}

/**
 * Register the socket under its identity, releasing the previous identity of
 * the same socket when it changed (for example after logging in mid-session).
 */
const attachSession = (io, socket, next) => {
    const previous = getSession(socket.id)
    if (previous && previous.identityKey !== next.identityKey) {
        leaveGameRooms(socket)
        const removed = removeSession(socket.id)
        if (removed?.remaining === 0) handleIdentityGone(io, removed)
    }
    addSession(socket.id, next)
}

export const handleConnectionEvents = (io, socket) => {
    socket.on('join', async (payload = {}, ack) => {
        const data = isObject(payload) ? payload : {}
        const token = data.token || socket.handshake.auth?.token || null
        const guestKey = guestKeyFrom(data.guestKey)

        let identity
        let identityKey
        let resolvedGuestKey = null

        if (token) {
            let user
            try {
                user = await verifyToken(token)
            } catch (error) {
                const code = authErrorCodeFor(error)
                if (code === 'internal_error') {
                    console.error(
                        '[Connection] Token verification failed:',
                        error?.message ?? error,
                    )
                }
                emitAuthError(socket, code)
                return
            }

            if (!user?.id) {
                emitAuthError(socket, 'invalid_token')
                return
            }
            if (user.blocked) {
                emitAuthError(socket, 'blocked')
                return
            }

            identity = registeredIdentity(user)
            identityKey = identityKeyForUser(user.id)
        } else {
            resolvedGuestKey = guestKey
            identity = guestIdentity(guestKey)
            identityKey = identityKeyForGuest(guestKey)
        }

        if (socket.connected === false) return

        attachSession(io, socket, {
            identityKey,
            identity,
            guestKey: resolvedGuestKey,
            token: token ?? null,
        })

        handleRankedReconnect(identityKey)

        const confirmed = {
            ...publicIdentity(identity),
            guestKey: resolvedGuestKey,
            activeGameId: null,
        }

        const game = resumeGameForSession(io, socket, identityKey)
        confirmed.activeGameId = game?.id ?? null

        socket.emit('joined', confirmed)
        if (typeof ack === 'function') ack(confirmed)
        sendPendingMatchesForSocket(socket)
        sendGames(io)

        console.log(
            `[Connection] ${identity.isGuest ? 'Guest' : 'User'} ${identity.nickname} joined (${socket.id})`,
        )
    })

    socket.on('leave', () => {
        const session = getSession(socket.id)
        if (session) handleSpectatorDisconnect(io, socket, session)
        releaseSocket(io, socket)
        leaveGameRooms(socket)
    })

    socket.on('disconnect', (reason) => {
        const session = getSession(socket.id)
        if (session) handleSpectatorDisconnect(io, socket, session)
        releaseSocket(io, socket)
        clearSocket(socket.id)
        console.log(`[Connection] Disconnected ${socket.id} (${reason})`)
    })
}
