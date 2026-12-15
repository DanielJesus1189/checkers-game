import { config } from '../services/config.js'
import { consume } from '../services/rateLimit.js'
import * as api from '../services/tournaments.js'
import { enqueueOutbox, initOutbox, startOutboxWorker } from '../services/outbox.js'
import { initJournal } from '../services/journal.js'
import { processRankedOutboxEntry, recoverRankedJournal } from '../services/rankedSettlement.js'
import { initTournamentCursor, saveTournamentEventCursor, tournamentEventCursor } from '../services/tournamentCursor.js'
import { randomUUID } from 'node:crypto'
import { addJournalEntry } from '../services/journal.js'
import { createGameRecord } from '../services/apiClient.js'
import { getSession, getIdentity, socketsFor, identityKeyForUser } from '../state/connection.js'
import { findActiveGameFor, games, startTurnClock } from '../state/game.js'
import { createBoard } from '../state/checkers.js'
import {
  tournamentState, getMatch, setMatch, deleteMatch,
  listMatchesForIdentity, linkUserMatch, unlinkUserMatch,
  subscribeSocket, unsubscribeSocket, socketsSubscribedTo, cleanupSocketSubscriptions,
  matchForIdentity, roundLabel, serializePendingMatch,
} from '../state/tournaments.js'
import { buildSnapshot } from '../services/gameView.js'
import { emitTournamentOutcome } from '../services/tournamentSettlement.js'

let timer = null
let ticking = false

const log = (...args) => console.log('[Tournaments]', ...args)
const warn = (...args) => console.warn('[Tournaments]', ...args)

const isEnabled = () => config.tournamentsRealtimeEnabled

const emitError = (socket, code, message) => socket.emit('game-error', { code, message })


const hash = (obj) => {
  try { return JSON.stringify(obj) } catch { return '' }
}

const getIdentityFromSocket = (socket) => {
  const session = getSession(socket.id)
  if (!session) return null
  return getIdentity(session.identityKey)
}

const emitToIdentity = (io, identityKey, event, payload) => {
  for (const sid of socketsFor(identityKey)) {
    io.to(sid).emit(event, payload)
  }
}

const matchPlayerIdentityKey = (userId) => (userId ? identityKeyForUser(userId) : null)

const buildPlayersById = (detail) => {
  const map = new Map()
  for (const p of detail?.players ?? []) map.set(Number(p.user_id), p)
  return map
}

const flattenMatches = (detail) => {
  const rounds = detail?.bracket ?? []
  const out = []
  for (const r of rounds) {
    for (const m of (r.matches ?? [])) out.push({ ...m, round: r.round ?? m.round })
  }
  return out
}

const ensureRecordForReadyMatch = (detail, m) => {
  const existing = getMatch(m.id)
  const playersById = buildPlayersById(detail)
  if (existing) {
    // update metadata
    existing.tournamentName = detail.name
    existing.round = m.round
    existing.rematchCount = Number(m.rematch_count ?? existing.rematchCount ?? 0)
    existing.maxPlayers = detail.max_players
    // refresh player info
    const p1 = playersById.get(Number(m.player1?.id))
    const p2 = playersById.get(Number(m.player2?.id))
    if (p1) existing.players.white = { id: p1.user_id, nickname: p1.nickname, rank: p1.rank ?? null, seed: p1.seed ?? null }
    if (p2) existing.players.black = { id: p2.user_id, nickname: p2.nickname, rank: p2.rank ?? null, seed: p2.seed ?? null }
    // keep deadline if already waiting
    if (!existing.deadlineAt && existing.status === 'waiting') {
      existing.deadlineAt = Date.now() + config.matchCheckinSeconds * 1000
    }
    // if match became in_progress in API and has game_uuid, mark playing
    if (m.status === 'in_progress' && m.game_uuid) {
      existing.status = 'playing'
      existing.gameId = existing.gameId || m.game_uuid
    }
    return { record: existing, isNew: false }
  }

  const p1 = playersById.get(Number(m.player1?.id)) || (m.player1 ? { user_id: m.player1.id, nickname: m.player1.nickname } : null)
  const p2 = playersById.get(Number(m.player2?.id)) || (m.player2 ? { user_id: m.player2.id, nickname: m.player2.nickname } : null)
  const record = {
    id: String(m.id),
    tournamentId: String(detail.id),
    tournamentName: detail.name,
    round: m.round,
    position: m.position ?? 0,
    status: m.status === 'in_progress' ? 'playing' : 'waiting',
    players: {
      white: p1 ? { id: Number(p1.user_id ?? p1.id), nickname: p1.nickname ?? 'Jogador', rank: p1.rank ?? null, seed: p1.seed ?? null } : null,
      black: p2 ? { id: Number(p2.user_id ?? p2.id), nickname: p2.nickname ?? 'Jogador', rank: p2.rank ?? null, seed: p2.seed ?? null } : null,
    },
    checkedIn: new Set(),
    deadlineAt: m.status === 'ready' ? Date.now() + config.matchCheckinSeconds * 1000 : null,
    gameId: m.game_uuid ?? null,
    rematchCount: Number(m.rematch_count ?? 0),
    maxPlayers: detail.max_players ?? 8,
    createdAt: Date.now(),
  }
  setMatch(record)
  const k1 = matchPlayerIdentityKey(record.players.white?.id)
  const k2 = matchPlayerIdentityKey(record.players.black?.id)
  if (k1) linkUserMatch(k1, record.id)
  if (k2) linkUserMatch(k2, record.id)
  return { record, isNew: true }
}

const emitPendingMatch = (io, record, { rematch = false } = {}) => {
  for (const color of ['white', 'black']) {
    const p = record.players[color]
    const ik = matchPlayerIdentityKey(p?.id)
    if (!ik) continue
    const payload = serializePendingMatch(record, color, { rematch: rematch || record.rematchCount > 0 })
    emitToIdentity(io, ik, 'tournament-match-ready', payload)
  }
}

const emitPendingMatchesToSocket = (socket) => {
  const identity = getIdentityFromSocket(socket)
  if (!identity || identity.isGuest || !identity.id) return
  const ik = identityKeyForUser(identity.id)
  const matches = listMatchesForIdentity(ik).filter((m) => m.status === 'waiting' || m.status === 'starting')
  const payload = matches.map((m) => {
    const color = matchForIdentity(m, identity)
    if (!color) return null
    return serializePendingMatch(m, color, { rematch: m.rematchCount > 0 })
  }).filter(Boolean)
  if (payload.length > 0) socket.emit('my-tournament-matches', payload)
}

const publicBracketPayload = (detail) => ({
  tournamentId: Number(detail.id),
  status: detail.status,
  champion: detail.winner_id ? { id: detail.winner_id } : null,
  bracket: detail.bracket ?? [],
})

const emitBracket = (io, detail, force = false) => {
  const tid = String(detail.id)
  const prev = tournamentState.byId.get(tid) || {}
  const payload = publicBracketPayload(detail)
  const h = hash(payload)
  const now = Date.now()
  if (!force && prev.hash === h) return
  if (!force && prev.lastBracketEmitAt && now - prev.lastBracketEmitAt < 1000) return
  tournamentState.byId.set(tid, { ...prev, detail, hash: h, lastFetch: now, lastBracketEmitAt: now })
  const event = { ...payload }
  for (const sock of socketsSubscribedTo(io, tid)) sock.emit('tournament-bracket', event)
}

const refreshTournament = async (io, tournamentId, { forceBracket = false } = {}) => {
  const detail = await api.getTournamentDetail(tournamentId)
  if (!detail) return null
  const tid = String(detail.id)
  const prev = tournamentState.byId.get(tid) || {}

  // detect finished/cancelled transitions
  if (prev.detail?.status !== detail.status) {
    if (detail.status === 'cancelled') {
      notifyTournamentCancelled(io, detail)
    }
    if (detail.status === 'finished') {
      notifyTournamentFinished(io, detail)
    }
  }

  // ready matches
  for (const m of flattenMatches(detail)) {
    if (m.status === 'ready' && m.player1?.id && m.player2?.id) {
      const { record, isNew } = ensureRecordForReadyMatch(detail, m)
      // emit ready if new or became ready again (rematch) and not currently playing/starting with a game
      if (isNew) {
        emitPendingMatch(io, record, { rematch: record.rematchCount > 0 })
      } else if (record.status === 'waiting' && !record.notifiedReady) {
        record.notifiedReady = true
        emitPendingMatch(io, record, { rematch: record.rematchCount > 0 })
      }
    }
    if (m.status === 'in_progress' && m.game_uuid) {
      const rec = getMatch(m.id)
      if (rec) { rec.status = 'playing'; rec.gameId = m.game_uuid }
    }
    if (m.status === 'finished') {
      const rec = getMatch(m.id)
      if (rec) {
        // cleanup links
        const k1 = matchPlayerIdentityKey(rec.players.white?.id)
        const k2 = matchPlayerIdentityKey(rec.players.black?.id)
        if (k1) unlinkUserMatch(k1, rec.id)
        if (k2) unlinkUserMatch(k2, rec.id)
        deleteMatch(rec.id)
      }
    }
  }

  // detect bracket change / emit
  const prevHash = prev.hash
  const nextPayload = publicBracketPayload(detail)
  const nextHash = hash(nextPayload)
  tournamentState.byId.set(tid, { ...prev, detail, hash: nextHash, lastFetch: Date.now(), lastBracketEmitAt: prev.lastBracketEmitAt ?? 0 })
  if (forceBracket || prevHash !== nextHash) emitBracket(io, detail, forceBracket)

  return detail
}

const notifyTournamentCancelled = (io, detail) => {
  for (const p of detail.players ?? []) {
    const ik = matchPlayerIdentityKey(p.user_id)
    if (ik) emitToIdentity(io, ik, 'tournament-cancelled', { tournamentId: Number(detail.id) })
  }
  for (const sock of socketsSubscribedTo(io, String(detail.id))) {
    sock.emit('tournament-cancelled', { tournamentId: Number(detail.id) })
  }
}

const notifyTournamentFinished = (io, detail) => {
  const tid = String(detail.id)
  const previous = tournamentState.byId.get(tid) ?? {}
  if (previous.finishedNotified) return

  const champion = (detail.players ?? []).find((p) => Number(p.user_id) === Number(detail.winner_id))
  const payloadBase = {
    tournamentId: Number(detail.id),
      champion: champion ? { nickname: champion.nickname } : { nickname: 'Campeão' },
  }
  for (const p of detail.players ?? []) {
    const ik = matchPlayerIdentityKey(p.user_id)
    if (!ik) continue
    emitToIdentity(io, ik, 'tournament-finished', { ...payloadBase, youAreChampion: Number(p.user_id) === Number(detail.winner_id), prize: null })
  }
  for (const sock of socketsSubscribedTo(io, String(detail.id))) {
    sock.emit('tournament-finished', { ...payloadBase, youAreChampion: false, prize: null })
  }
  tournamentState.byId.set(tid, { ...previous, detail: previous.detail ?? detail, finishedNotified: true })
}

const handleCheckin = async (io, socket, payload = {}) => {
  if (!isEnabled()) return emitError(socket, 'tournaments_disabled', 'Os torneios em tempo real não estão disponíveis.')
  const identity = getIdentityFromSocket(socket)
  if (!identity) return emitError(socket, 'not_joined', 'Tens de entrar antes de interagir.')
  if (identity.isGuest || !identity.id) return emitError(socket, 'not_a_player', 'Apenas jogadores registados podem participar em torneios.')

  if (!consume(socket.id, 'tournament-checkin', { capacity: 10, refillIntervalMs: 3000 })) {
    return emitError(socket, 'rate_limited', 'Demasiados pedidos. Tenta novamente.')
  }

  const tournamentId = String(payload.tournamentId ?? '')
  const matchId = String(payload.matchId ?? '')
  if (!tournamentId || !matchId) return emitError(socket, 'invalid_payload', 'Pedido de confirmação de presença inválido.')

  const record = getMatch(matchId)
  if (!record || record.tournamentId !== tournamentId) return emitError(socket, 'match_not_found', 'Partida não encontrada.')
  if (record.status !== 'waiting') return emitError(socket, 'match_not_ready', 'A partida já não está disponível para confirmação de presença.')
  if (!record.deadlineAt || Date.now() > record.deadlineAt) return emitError(socket, 'deadline_passed', 'O prazo de check-in terminou.')

  const color = matchForIdentity(record, identity)
  if (!color) return emitError(socket, 'not_a_player', 'Não participas nesta partida.')

  const active = findActiveGameFor(identityKeyForUser(identity.id))
  if (active && active.id !== record.gameId) {
    return emitError(socket, 'already_in_game', 'Já tens um jogo ativo. Termina ou desiste desse jogo antes de fazer check-in.')
  }

  record.checkedIn.add(color)
  // notify both players
  for (const c of ['white', 'black']) {
    const p = record.players[c]
    const ik = matchPlayerIdentityKey(p?.id)
    if (!ik) continue
    emitToIdentity(io, ik, 'tournament-match-update', {
      tournamentId: Number(record.tournamentId),
      matchId: Number(record.id),
      checkedIn: [...record.checkedIn].map((cc) => (cc === c ? 'you' : 'opponent')),
    })
  }

  if (record.checkedIn.has('white') && record.checkedIn.has('black')) {
    await startTournamentMatch(io, record).catch((err) => {
      warn('startTournamentMatch failed', err?.message || err)
      record.status = 'waiting' // allow retry by coordinator/checkin
    })
  }
}

const startTournamentMatch = async (io, record) => {
  if (record.status === 'starting' || record.status === 'playing') return
  record.status = 'starting'

  const white = record.players.white
  const black = record.players.black
  if (!white?.id || !black?.id) throw new Error('missing_players')

  const gameId = record.gameId || randomUUID()
  record.gameId = gameId

  // Create game in API (idempotent by uuid)
  const createPayload = {
    uuid: gameId,
    type: 'T',
    player1_id: white.id,
    player2_id: black.id,
    is_public: true,
  }
  try {
    await createGameRecord(createPayload)
  } catch (err) {
    if (err?.status !== 409) throw err
  }

  // Link to tournament match
  const linkRes = await api.attachTournamentGame(record.tournamentId, record.id, { game_uuid: gameId })
  if (!linkRes.ok && linkRes.status !== 409) {
    const err = new Error(`link_failed_${linkRes.status}`)
    err.status = linkRes.status
    throw err
  }

  // create in-memory game
  const whiteIdentity = { id: white.id, nickname: white.nickname, rank: white.rank ?? null, isGuest: false, identityKey: identityKeyForUser(white.id) }
  const blackIdentity = { id: black.id, nickname: black.nickname, rank: black.rank ?? null, isGuest: false, identityKey: identityKeyForUser(black.id) }

  let game = games.get(gameId)
  if (!game) {
    const nowMs = Date.now()
    game = {
      id: gameId,
      status: 'playing',
      type: 'tournament',
      isPublic: true,
      creator: { identityKey: whiteIdentity.identityKey, nickname: whiteIdentity.nickname, rank: whiteIdentity.rank ?? null, isGuest: false, id: whiteIdentity.id },
      creatorColor: 'white',
      board: createBoard(),
      turn: 'white',
      moveNumber: 0,
      moves: 0,
      history: [],
      lastMove: null,
      result: null,
      winner: null,
      endReason: null,
      drawOffer: null,
      drawCooldowns: { white: 0, black: 0 },
      createdAt: new Date(nowMs).toISOString(),
      beganAt: new Date(nowMs).toISOString(),
      startedAt: new Date(nowMs).toISOString(),
      finishedAt: null,
      updatedAt: new Date(nowMs).toISOString(),
      endedAt: null,
      clock: { initialMs: config.gameClockSeconds * 1000, remaining: { white: config.gameClockSeconds * 1000, black: config.gameClockSeconds * 1000 }, startedAt: null, timer: null },
      clocks: { whiteMs: config.gameClockSeconds * 1000, blackMs: config.gameClockSeconds * 1000 },
      white: { ...whiteIdentity, identityKey: whiteIdentity.identityKey, connected: socketsFor(whiteIdentity.identityKey).length > 0, disconnectedAt: null },
      black: { ...blackIdentity, identityKey: blackIdentity.identityKey, connected: socketsFor(blackIdentity.identityKey).length > 0, disconnectedAt: null },
      legalMoves: [],
      persistence: { startStatus: 'done', finishStatus: 'idle', attempts: 0 },
      tournament: {
        id: Number(record.tournamentId),
        name: record.tournamentName,
        round: record.round,
        roundLabel: roundLabel(record.round, record.maxPlayers || 8),
        rematch: record.rematchCount > 0,
        matchId: Number(record.id),
      },
    }
    games.set(gameId, game)
    await addJournalEntry({
      gameId,
      type: 'tournament',
      tournamentId: record.tournamentId,
      matchId: record.id,
      players: {
        white: { id: whiteIdentity.id, nickname: whiteIdentity.nickname, identityKey: whiteIdentity.identityKey },
        black: { id: blackIdentity.id, nickname: blackIdentity.nickname, identityKey: blackIdentity.identityKey },
      },
    })
  }

  // mark started/playing
  game.status = 'playing'
  startTurnClock(game)
  record.status = 'playing'

  // join sockets to room and emit
  for (const color of ['white','black']) {
    const p = record.players[color]
    const ik = matchPlayerIdentityKey(p?.id)
    for (const sid of socketsFor(ik)) {
      const s = io.sockets.sockets.get(sid)
      if (s) s.join(`game-${gameId}`)
    }
  }

  for (const color of ['white','black']) {
    const p = record.players[color]
    const ik = matchPlayerIdentityKey(p?.id)
    emitToIdentity(io, ik, 'tournament-match-start', { tournamentId: Number(record.tournamentId), matchId: Number(record.id), gameId })
  }

  for (const color of ['white','black']) {
    const p = record.players[color]
    const ik = matchPlayerIdentityKey(p?.id)
    for (const sid of socketsFor(ik)) io.to(sid).emit('game-change', { game: buildSnapshot(game, color) })
  }
  for (const sid of io.sockets.adapter.rooms.get(`game-${game.id}-spectators`) ?? []) {
    io.to(sid).emit('game-change', { game: buildSnapshot(game, null, { spectator: true }) })
  }
}

const processDeadlines = async (io) => {
  const now = Date.now()
  for (const record of [...tournamentState.matches.values()]) {
    if (record.status !== 'waiting' || !record.deadlineAt || now < record.deadlineAt) continue
    if (record._walkoverInFlight) continue
    record._walkoverInFlight = true
    try {
      await handleDeadline(io, record)
    } catch (err) {
      warn('deadline handling failed', record.id, err?.message || err)
      record._walkoverInFlight = false
    }
  }
}

const handleDeadline = async (io, record) => {
  const whiteChecked = record.checkedIn.has('white')
  const blackChecked = record.checkedIn.has('black')
  const reason = 'no_show'
  let winnerId
  if (whiteChecked && !blackChecked) winnerId = record.players.white?.id ?? null
  else if (blackChecked && !whiteChecked) winnerId = record.players.black?.id ?? null
  else {
    // nobody checked in: higher seed wins (lower seed number is better). Fallback to lower id.
    const w = record.players.white
    const b = record.players.black
    const ws = w?.seed ?? 9999
    const bs = b?.seed ?? 9999
    if (ws !== bs) winnerId = ws < bs ? w?.id : b?.id
    else winnerId = (Number(w?.id) <= Number(b?.id)) ? w?.id : b?.id
  }

  if (!winnerId) { record._walkoverInFlight = false; return }

  // call internal walkover (durable-ish: retry/outbox simple)
  const res = await api.reportWalkover(record.tournamentId, record.id, winnerId)
  if (!res.ok && ![404,409].includes(res.status)) {
    // Durable retry: gameId is the match id so outbox de-duplication stays per match.
    await enqueueOutbox({
      type: 'tournament_walkover',
      gameId: String(record.id),
      tournamentId: Number(record.tournamentId),
      matchId: Number(record.id),
      winnerId: Number(winnerId),
      players: record.players,
      attempts: 0,
    })
  }

  if (!res.ok) {
    if ([404, 409].includes(res.status)) {
      warn('walkover rejected by API; bracket left unchanged', record.id, res.status)
      record._walkoverInFlight = false
      return
    }

    // The durable outbox will emit the outcome only after API confirmation.
    const k1 = matchPlayerIdentityKey(record.players.white?.id)
    const k2 = matchPlayerIdentityKey(record.players.black?.id)
    if (k1) unlinkUserMatch(k1, record.id)
    if (k2) unlinkUserMatch(k2, record.id)
    deleteMatch(record.id)
    return
  }

  const settlement = res.data?.data?.settlement ?? res.data?.settlement ?? {}
  emitTournamentOutcome(io, {
    tournamentId: record.tournamentId,
    players: record.players,
    settlement: { ...settlement, winner_id: winnerId },
    gameId: null,
  })

  const winnerColor = Number(record.players.white?.id) === Number(winnerId) ? 'white' : 'black'
  for (const color of ['white','black']) {
    const p = record.players[color]
    const ik = matchPlayerIdentityKey(p?.id)
    if (!ik) continue
    emitToIdentity(io, ik, 'tournament-walkover', {
      tournamentId: Number(record.tournamentId),
      matchId: Number(record.id),
      winner: color === winnerColor ? 'you' : 'opponent',
      reason,
    })
  }

  // cleanup record; bracket refresh will emit advancement
  const k1 = matchPlayerIdentityKey(record.players.white?.id)
  const k2 = matchPlayerIdentityKey(record.players.black?.id)
  if (k1) unlinkUserMatch(k1, record.id)
  if (k2) unlinkUserMatch(k2, record.id)
  deleteMatch(record.id)
  await refreshTournament(io, record.tournamentId, { forceBracket: true }).catch(() => {})
}

export const tick = async (io) => {
  if (!isEnabled() || ticking) return
  ticking = true
  try {
    // API push feed: admin start/cancel writes an internal event in the same
    // transaction. Replaying old events is harmless (bracket refresh only).
    try {
      const events = await api.getTournamentEvents(tournamentEventCursor())
      for (const event of events) {
        const id = Number(event?.id) || 0
        if (id <= tournamentEventCursor()) continue
        let processed = true
        if (['started', 'cancelled', 'finished'].includes(event?.type)) {
          try {
            await refreshTournament(io, event.tournament_id ?? event.tournamentId, { forceBracket: true })
          } catch (err) {
            processed = false
            warn('event refresh failed', event?.type, err?.message || err)
          }
        }
        if (!processed) break
        await saveTournamentEventCursor(id)
      }
    } catch (err) {
      warn('event feed unavailable, falling back to poll', err?.message || err)
    }

    const list = await api.listInProgressTournaments()
    for (const t of list) {
      await refreshTournament(io, t.id).catch((err) => warn('refresh failed', t.id, err?.message || err))
    }
    await processDeadlines(io)
  } catch (err) {
    warn('tick error', err?.message || err)
  } finally {
    ticking = false
  }
}

export const startTournaments = async (io) => {
  if (!isEnabled()) {
    log('Real-time coordinator disabled (TOURNAMENTS_REALTIME_ENABLED=false)')
    return
  }
  if (timer) return

  // Ranked owns the shared durable worker when enabled. Tournament-only
  // deployments still need the same journal/outbox worker for finishes and
  // walkover retries.
  if (!config.rankedEnabled) {
    await initOutbox()
    await initJournal()
    await recoverRankedJournal()
    startOutboxWorker((entry) => processRankedOutboxEntry(io, entry))
  }

  await initTournamentCursor()

  tournamentState.started = true
  timer = setInterval(() => { void tick(io) }, Math.max(1000, config.tournamentPollSeconds * 1000))
  timer.unref?.()
  void tick(io)
  log('Coordinator started')
}

export const stopTournaments = () => {
  if (timer) clearInterval(timer)
  timer = null
  tournamentState.started = false
}

export const handleTournamentEvents = (io, socket) => {
  socket.on('tournament-subscribe', async (payload = {}) => {
    if (!isEnabled()) return
    if (!consume(socket.id, 'tournament-sub', { capacity: 10, refillIntervalMs: 2000 })) {
      return emitError(socket, 'rate_limited', 'Demasiados pedidos. Tenta novamente.')
    }
    const tournamentId = String(payload.tournamentId ?? '')
  if (!tournamentId) return emitError(socket, 'invalid_payload', 'Pedido inválido.')
    const sub = subscribeSocket(socket.id, tournamentId, 10)
    if (!sub.ok) return emitError(socket, 'too_many_subscriptions', 'Demasiadas subscrições de torneio.')
    try {
      const detail = await api.getTournamentDetail(tournamentId)
      if (detail) socket.emit('tournament-bracket', publicBracketPayload(detail))
    } catch {
      // ignore
    }
  })

  socket.on('tournament-unsubscribe', (payload = {}) => {
    if (!isEnabled()) return
    unsubscribeSocket(socket.id, payload.tournamentId ? String(payload.tournamentId) : null)
  })

  socket.on('tournament-checkin', async (payload = {}) => {
    await handleCheckin(io, socket, payload)
  })

  socket.on('disconnect', () => {
    cleanupSocketSubscriptions(socket.id)
  })
}

export const notifyTournamentGameFinished = async (io, game) => {
  if (!isEnabled() || !game?.tournament?.id) return
  await refreshTournament(io, game.tournament.id, { forceBracket: true }).catch((err) => warn('refresh after finish failed', err?.message || err))
}

export const notifyTournamentWalkoverApplied = async (io, tournamentId) => {
  if (!isEnabled() || !tournamentId) return
  await refreshTournament(io, tournamentId, { forceBracket: true })
}

// hook used by connection join
export const sendPendingMatchesForSocket = (socket) => {
  if (!isEnabled()) return
  emitPendingMatchesToSocket(socket)
}
