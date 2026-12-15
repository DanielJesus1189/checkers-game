export const tournamentState = {
  byId: new Map(), // tournamentId -> { detail, hash, lastFetch, lastBracketEmitAt }
  matches: new Map(), // matchId -> match record
  subscriptions: new Map(), // socketId -> Set(tournamentId)
  userMatches: new Map(), // identityKey -> Set(matchId)
  started: false,
}

export const resetTournamentState = () => {
  tournamentState.byId.clear()
  tournamentState.matches.clear()
  tournamentState.subscriptions.clear()
  tournamentState.userMatches.clear()
  tournamentState.started = false
}

export const getMatch = (matchId) => tournamentState.matches.get(String(matchId)) ?? null
export const setMatch = (match) => { tournamentState.matches.set(String(match.id), match); return match }
export const deleteMatch = (matchId) => tournamentState.matches.delete(String(matchId))

export const listMatchesForIdentity = (identityKey) => {
  const ids = tournamentState.userMatches.get(identityKey)
  if (!ids) return []
  return [...ids].map((id) => tournamentState.matches.get(String(id))).filter(Boolean)
}

export const linkUserMatch = (identityKey, matchId) => {
  if (!identityKey) return
  const set = tournamentState.userMatches.get(identityKey) ?? new Set()
  set.add(String(matchId))
  tournamentState.userMatches.set(identityKey, set)
}

export const unlinkUserMatch = (identityKey, matchId) => {
  const set = tournamentState.userMatches.get(identityKey)
  if (!set) return
  set.delete(String(matchId))
  if (set.size === 0) tournamentState.userMatches.delete(identityKey)
}

export const subscribeSocket = (socketId, tournamentId, limit = 10) => {
  const set = tournamentState.subscriptions.get(socketId) ?? new Set()
  if (set.has(String(tournamentId))) return { ok: true }
  if (set.size >= limit) return { ok: false, reason: 'too_many_subscriptions' }
  set.add(String(tournamentId))
  tournamentState.subscriptions.set(socketId, set)
  return { ok: true }
}

export const unsubscribeSocket = (socketId, tournamentId) => {
  const set = tournamentState.subscriptions.get(socketId)
  if (!set) return
  if (tournamentId) set.delete(String(tournamentId))
  else set.clear()
  if (set.size === 0) tournamentState.subscriptions.delete(socketId)
}

export const socketsSubscribedTo = (io, tournamentId) => {
  // iterate tracked subscriptions; cheap enough for small scale
  const result = []
  for (const [socketId, set] of tournamentState.subscriptions.entries()) {
    if (!set.has(String(tournamentId))) continue
    const sock = io.sockets.sockets.get(socketId)
    if (sock) result.push(sock)
    else tournamentState.subscriptions.delete(socketId)
  }
  return result
}

export const cleanupSocketSubscriptions = (socketId) => {
  tournamentState.subscriptions.delete(socketId)
}

export const makeMatchRecord = ({ tournament, match, playersById }) => {
  const p1 = playersById.get(match.player1?.id) || match.player1 || null
  const p2 = playersById.get(match.player2?.id) || match.player2 || null
  return {
    id: String(match.id),
    tournamentId: String(tournament.id),
    tournamentName: tournament.name,
    round: match.round ?? match.round_number ?? 1,
    position: match.position ?? 0,
    status: 'waiting', // waiting|starting|playing
    players: {
      white: p1 ? { id: p1.user_id ?? p1.id, nickname: p1.nickname, rank: p1.rank ?? null, seed: p1.seed ?? null } : null,
      black: p2 ? { id: p2.user_id ?? p2.id, nickname: p2.nickname, rank: p2.rank ?? null, seed: p2.seed ?? null } : null,
    },
    checkedIn: new Set(),
    deadlineAt: null,
    gameId: null,
    rematchCount: Number(match.rematch_count ?? 0),
    createdAt: Date.now(),
  }
}

export const matchForIdentity = (match, identity) => {
  if (!identity || identity.isGuest || !identity.id) return null
  const uid = Number(identity.id)
  if (Number(match.players.white?.id) === uid) return 'white'
  if (Number(match.players.black?.id) === uid) return 'black'
  return null
}

export const opponentColor = (color) => (color === 'white' ? 'black' : 'white')

export const roundLabelKey = (round, maxPlayers) => {
  const total = Math.ceil(Math.log2(maxPlayers || 8))
  const remaining = total - round + 1
  if (remaining === 1) return 'final'
  if (remaining === 2) return 'semifinal'
  if (remaining === 3) return 'quarterfinal'
  return 'round'
}

export const roundLabel = (round, maxPlayers) => {
  const key = roundLabelKey(round, maxPlayers)
  const map = { final: 'Final', semifinal: 'Meias-finais', quarterfinal: 'Quartos de final', round: `Ronda ${round}` }
  return map[key] || `Ronda ${round}`
}

export const serializePendingMatch = (match, color, { now = Date.now(), rematch = false } = {}) => {
  const opp = match.players[opponentColor(color)]
  return {
    tournamentId: Number(match.tournamentId),
    tournamentName: match.tournamentName,
    matchId: Number(match.id),
    round: match.round,
    roundLabelKey: roundLabelKey(match.round, match.maxPlayers || 8),
    opponent: opp ? { nickname: opp.nickname, rank: opp.rank ?? null } : null,
    deadlineAt: match.deadlineAt ? new Date(match.deadlineAt).toISOString() : null,
    serverNow: new Date(now).toISOString(),
    checkedIn: [...(match.checkedIn ?? [])].map((checkedColor) => checkedColor === color ? 'you' : 'opponent'),
    rematch: Boolean(rematch || match.rematchCount > 0),
    yourColor: color,
  }
}
