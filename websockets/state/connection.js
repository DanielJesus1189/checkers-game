const sessions = new Map()
const identities = new Map()

/**
 * Identity keys never travel to the client. They are derived on the server
 * from the verified user id or from the server-issued guest key.
 */
export const identityKeyForUser = (id) => `u:${id}`
export const identityKeyForGuest = (guestKey) => `g:${guestKey}`

export const publicIdentity = (identity) => ({
    id: identity.id ?? null,
    nickname: identity.nickname,
    rank: identity.rank ?? null,
    isGuest: Boolean(identity.isGuest),
})

/**
 * Attach a socket to a server-resolved identity. Several sockets may share the
 * same identity (multiple tabs); only the last socket leaving makes the player
 * disconnected.
 */
export const addSession = (socketId, { identityKey, identity, guestKey = null, token = null }) => {
    removeSession(socketId)

    const record = identities.get(identityKey) ?? { identity, sockets: new Set(), token: null }
    record.identity = identity
    record.token = token ?? record.token ?? null
    record.sockets.add(socketId)
    identities.set(identityKey, record)

    const session = { socketId, identityKey, identity, guestKey, token: token ?? null }
    sessions.set(socketId, session)
    return session
}

/**
 * Detach a socket. Returns the removed session and how many sockets of the same
 * identity remain connected.
 */
export const removeSession = (socketId) => {
    const session = sessions.get(socketId)
    if (!session) return null

    sessions.delete(socketId)
    const record = identities.get(session.identityKey)
    record?.sockets.delete(socketId)

    const remaining = record?.sockets.size ?? 0
    if (record && remaining === 0) {
        identities.delete(session.identityKey)
    }

    return { ...session, remaining }
}

export const getSession = (socketId) => sessions.get(socketId) ?? null

export const getIdentity = (identityKey) => identities.get(identityKey)?.identity ?? null

export const socketsFor = (identityKey) => [
    ...(identities.get(identityKey)?.sockets ?? new Set()),
]

export const isIdentityConnected = (identityKey) => socketsFor(identityKey).length > 0

export const allSessions = () => [...sessions.values()]

export const clearSessions = () => {
    sessions.clear()
    identities.clear()
}
