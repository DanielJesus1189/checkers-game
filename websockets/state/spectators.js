/**
 * In-memory spectator registry.
 *
 * Spectators are tracked per game and per identity (so multiple tabs from the
 * same person count once). Socket ids are tracked so a reconnect/disconnect can
 * replace/remove a single tab without dropping the other tabs of the identity.
 *
 * No imports from events/ or the server to avoid cycles.
 */

const games = new Map() // gameId -> { identities: Map(identityKey, Set<socketId>) }
const watchingBySocket = new Map() // socketId -> Set<gameId>

const entryFor = (gameId) => {
  let entry = games.get(gameId)
  if (!entry) {
    entry = { identities: new Map() }
    games.set(gameId, entry)
  }
  return entry
}

const pruneEmpty = (gameId, entry) => {
  if (entry.identities.size === 0) games.delete(gameId)
}

export const getSpectatorCount = (gameId) => {
  const entry = games.get(gameId)
  return entry ? entry.identities.size : 0
}

export const isWatching = (gameId, identityKey) => {
  const entry = games.get(gameId)
  return Boolean(entry?.identities.has(identityKey))
}

export const watchingCountForIdentity = (identityKey) => {
  let count = 0
  for (const entry of games.values()) {
    if (entry.identities.has(identityKey)) count += 1
  }
  return count
}

export const listWatchedGameIds = (socketId) => [...(watchingBySocket.get(socketId) ?? [])]

/**
 * Register a socket as watching a game. Returns:
 * - { ok: true, changed } where changed means a new identity was added
 * - { ok: false, code }
 */
export const watchGame = (gameId, identityKey, socketId, limits = {}) => {
  const maxPerGame = Number.isFinite(limits.maxPerGame) ? limits.maxPerGame : 100
  const maxPerIdentity = Number.isFinite(limits.maxPerIdentity) ? limits.maxPerIdentity : 3

  const entry = entryFor(gameId)
  const existing = entry.identities.get(identityKey)

  if (!existing) {
    if (entry.identities.size >= maxPerGame) {
      pruneEmpty(gameId, entry)
      return { ok: false, code: 'too_many_spectators' }
    }
    if (watchingCountForIdentity(identityKey) >= maxPerIdentity) {
      pruneEmpty(gameId, entry)
      return { ok: false, code: 'too_many_watching' }
    }
    const sockets = new Set([socketId])
    entry.identities.set(identityKey, sockets)
    const watched = watchingBySocket.get(socketId) ?? new Set()
    watched.add(gameId)
    watchingBySocket.set(socketId, watched)
    return { ok: true, changed: true }
  }

  existing.add(socketId)
  const watched = watchingBySocket.get(socketId) ?? new Set()
  watched.add(gameId)
  watchingBySocket.set(socketId, watched)
  return { ok: true, changed: false }
}

/**
 * Remove a socket from a game's spectator entry. Returns changed=true when the
 * identity had no remaining sockets and was removed.
 */
export const unwatchGame = (gameId, identityKey, socketId) => {
  const watched = watchingBySocket.get(socketId)
  if (watched) {
    watched.delete(gameId)
    if (watched.size === 0) watchingBySocket.delete(socketId)
  }

  const entry = games.get(gameId)
  if (!entry) return { changed: false }

  const sockets = entry.identities.get(identityKey)
  if (!sockets) {
    pruneEmpty(gameId, entry)
    return { changed: false }
  }

  sockets.delete(socketId)
  if (sockets.size > 0) {
    return { changed: false }
  }

  entry.identities.delete(identityKey)
  pruneEmpty(gameId, entry)
  return { changed: true }
}

/**
 * Remove a socket from all watched games. Returns gameIds whose spectator count
 * changed (identity removed).
 */
export const removeSocketFromAllGames = (identityKey, socketId) => {
  const watched = watchingBySocket.get(socketId)
  if (!watched || watched.size === 0) return []

  const changed = []
  for (const gameId of [...watched]) {
    const result = unwatchGame(gameId, identityKey, socketId)
    if (result.changed) changed.push(gameId)
  }
  return changed
}

export const removeGameSpectators = (gameId) => {
  const entry = games.get(gameId)
  if (!entry) return
  for (const sockets of entry.identities.values()) {
    for (const socketId of sockets) {
      const watched = watchingBySocket.get(socketId)
      if (!watched) continue
      watched.delete(gameId)
      if (watched.size === 0) watchingBySocket.delete(socketId)
    }
  }
  games.delete(gameId)
}

export const resetSpectators = () => {
  games.clear()
  watchingBySocket.clear()
}
