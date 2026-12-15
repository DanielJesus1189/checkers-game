import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import { mkdtemp, rm } from 'node:fs/promises'
import os from 'node:os'
import path from 'node:path'
import { after, before, beforeEach, test } from 'node:test'
import { io as createClient } from 'socket.io-client'

import { configure } from '../services/config.js'
import { resetPersistence } from '../services/persistence.js'
import { resetRateLimits } from '../services/rateLimit.js'
import { enqueueOutbox, getOutboxState, resetOutbox, stopOutboxWorker } from '../services/outbox.js'
import { addJournalEntry, resetJournal } from '../services/journal.js'
import { recoverRankedJournal } from '../services/rankedSettlement.js'
import { processRankedOutboxEntry } from '../services/rankedSettlement.js'
import { resetTournamentCursor, tournamentEventCursor } from '../services/tournamentCursor.js'
import { setSettingsOverride } from '../services/settings.js'
import { clearSessions } from '../state/connection.js'
import { resetGames } from '../state/game.js'
import { shutdownGameState } from '../events/game.js'
import { tick as runTournamentTick } from '../events/tournament.js'
import { resetTournamentState } from '../state/tournaments.js'
import { serverStart, serverStop } from '../server.js'

const makeApiStub = () => {
  const calls = []
  let finishStatus = 200
  let events = []
  let detailFailures = 0
  const tournaments = [{
    id: 1, name: 'Torneio Teste', status: 'in_progress', entry_fee: 10, max_players: 4, pool: 40, winner_id: null,
    players: [
      { user_id: 10, nickname: 'Ana', rank: 1200, seed: 1, eliminated_round: null },
      { user_id: 20, nickname: 'Bruno', rank: 1100, seed: 2, eliminated_round: null },
    ],
    bracket: [{ round: 1, matches: [{ id: 100, position: 1, player1:{id:10,nickname:'Ana'}, player2:{id:20,nickname:'Bruno'}, winner_id:null, status:'ready', rematch_count:0, game_uuid:null }] }],
  }]
  const handler = async (url, opts={}) => {
    const u = String(url)
    const method = (opts.method || 'GET').toUpperCase()
    calls.push({ url:u, method, body: opts.body ? JSON.parse(opts.body) : null })
    const json = (data, status=200) => ({ ok: status>=200 && status<300, status, json: async()=>data, text: async()=>JSON.stringify(data) })
    if (u.includes('/api/tournaments?status=in_progress')) return json({ data: tournaments.map(t => ({id:t.id,name:t.name,status:t.status})) })
    if (u.includes('/api/internal/tournament-events')) return json({ data: events })
    if (u.match(/\/api\/tournaments\/1$/)) {
      if (detailFailures > 0) {
        detailFailures -= 1
        return json({ message: 'temporary detail failure' }, 503)
      }
      return json({ data: tournaments[0] })
    }
    if (u.includes('/api/internal/tournaments/1/next-matches')) return json({ data: [{id:100, round:1, position:1, player1:{id:10,nickname:'Ana'}, player2:{id:20,nickname:'Bruno'}}] })
    if (u.includes('/api/internal/games') && method==='POST' && !u.includes('/finish') && !u.includes('/cancel')) return json({ data:{ uuid: JSON.parse(opts.body).uuid } }, 201)
    if (u.includes('/internal/tournaments/1/matches/100/game')) return json({ data:{ ok:true } })
    if (u.includes('/internal/tournaments/1/matches/100/walkover')) return json({ data:{ ok:true } })
    if (u.includes('/finish')) {
      if (finishStatus !== 200) return json({ message: 'finish rejected' }, finishStatus)
      const finish = JSON.parse(opts.body)
      const winnerId = finish.winner_id
      return json({ data:{ game:{ id:1, winner_id: winnerId, status:'E' } }, settlement:{
        winner_id: winnerId,
        winner_nickname: winnerId === 10 ? 'Ana' : 'Bruno',
        prize: 0,
        rank_changes: [{side:'player1',user_id:10,before:1200,after:1216,delta:16},{side:'player2',user_id:20,before:1100,after:1084,delta:-16}],
        tournament_prizes: [{user_id:winnerId,amount:30,round:1,is_final:false}],
        refunds: [],
        balances: [{user_id:10,balance:100},{user_id:20,balance:90}],
        tournament:{tournament_id:1,match_id:100,status:'in_progress',champion_id:null,match_winner_id:winnerId,round:1,rematch_count:0,tournament_prizes:[{user_id:winnerId,amount:30}],result:winnerId===10?'advanced':'eliminated'},
      } }, 200)
    }
    if (u.includes('/internal/auth/verify')) {
      const token = (opts.headers?.Authorization || '').replace('Bearer ','')
      if (token==='t1') return json({ data:{ id:10, nickname:'Ana', rank:1200, blocked:false } })
      if (token==='t2') return json({ data:{ id:20, nickname:'Bruno', rank:1100, blocked:false } })
      return json({ message:'Unauthenticated' }, 401)
    }
    if (u.includes('/api/settings/public')) return json({ data:{ gameClockSeconds:600, rankedEntryFee:5 } })
    return json({ message:'not found' }, 404)
  }
  return {
    calls,
    handler,
    setFinishStatus: (status) => { finishStatus = status },
    setEvents: (nextEvents) => { events = nextEvents },
    failNextDetails: (count) => { detailFailures = count },
  }
}

const BASE_SETTINGS = { gameClockSeconds: 600, reconnectGraceSeconds: 0.15 }
let ioServer, url, apiStub
let stateDir
const clients = []
const connect = async (token) => {
  const client = createClient(url, { transports: ['websocket'], forceNew: true, reconnection: false, auth: token ? { token } : {} })
  clients.push(client)
  await new Promise((resolve, reject) => { const timer=setTimeout(()=>reject(new Error('connect timeout')),3000); client.once('connect',()=>{clearTimeout(timer);resolve()}); client.once('connect_error',reject) })
  return client
}
const waitFor = (socket, event, predicate = () => true, timeoutMs = 3000) => new Promise((resolve, reject) => {
  const timer = setTimeout(() => { socket.off(event, handler); reject(new Error(`timeout waiting for ${event}`)) }, timeoutMs)
  const handler = (payload) => { if (!predicate(payload)) return; clearTimeout(timer); socket.off(event, handler); resolve(payload) }
  socket.on(event, handler)
})

before(async () => {
  stateDir = await mkdtemp(path.join(os.tmpdir(), 'checkers-tournament-'))
})

beforeEach(async () => {
  apiStub = makeApiStub()
  globalThis.fetch = apiStub.handler
  configure({ tournamentsRealtimeEnabled: true, tournamentPollSeconds: 1, matchCheckinSeconds: 2, tournamentCacheTtlMs: 0, persistenceAttempts: 1, persistenceRetryDelayMs: 0, stateDir })
  setSettingsOverride(BASE_SETTINGS)
  resetGames(); clearSessions(); resetRateLimits(); resetPersistence(); shutdownGameState(); resetTournamentState()
  await resetOutbox(); await resetJournal(); await resetTournamentCursor()
  if (ioServer) await serverStop()
  ioServer = serverStart(0, { corsOrigin: 'http://localhost:5173', rankedEnabled: false })
  url = `http://localhost:${ioServer.httpServer.address().port}`
})

after(async () => {
  for (const c of clients.splice(0)) if (c.connected) c.disconnect()
  if (ioServer) await serverStop()
  if (stateDir) await rm(stateDir, { recursive: true, force: true })
})

test('torneio: ready -> check-in dos dois -> jogo criado e iniciado', async () => {
  const a = await connect('t1')
  const b = await connect('t2')
  const ja = waitFor(a,'joined')
  const jb = waitFor(b,'joined')
  a.emit('join', { token:'t1' }); b.emit('join', { token:'t2' })
  await Promise.all([ja,jb])

  const readyA = waitFor(a,'tournament-match-ready', p => p.matchId===100, 5000)
  const readyB = waitFor(b,'tournament-match-ready', p => p.matchId===100, 5000)
  const [ra, rb] = await Promise.all([readyA, readyB])
  assert.equal(ra.tournamentId, 1)
  assert.equal(rb.opponent.nickname, 'Ana')

  const startA = waitFor(a,'tournament-match-start', p => p.matchId===100, 5000)
  const startB = waitFor(b,'tournament-match-start', p => p.matchId===100, 5000)
  a.emit('tournament-checkin', { tournamentId:1, matchId:100 })
  b.emit('tournament-checkin', { tournamentId:1, matchId:100 })
  const [sa] = await Promise.all([startA, startB])
  assert.ok(sa.gameId)

  // game should be created and linked
  assert.ok(apiStub.calls.some(c => c.url.includes('/api/internal/games') && c.method==='POST' && c.body?.type==='T'))
  assert.ok(apiStub.calls.some(c => c.url.includes('/matches/100/game') && c.method==='POST'))
})

test('torneio: proposta de empate recusada', async () => {
  const a = await connect('t1'); const b = await connect('t2')
  a.emit('join', { token:'t1' }); b.emit('join', { token:'t2' })
  await Promise.all([waitFor(a,'joined'), waitFor(b,'joined')])
  await Promise.all([waitFor(a,'tournament-match-ready',p=>p.matchId===100,5000), waitFor(b,'tournament-match-ready',p=>p.matchId===100,5000)])
  const startA = waitFor(a,'tournament-match-start',p=>p.matchId===100,5000)
  const startB = waitFor(b,'tournament-match-start',p=>p.matchId===100,5000)
  a.emit('tournament-checkin', { tournamentId:1, matchId:100 })
  b.emit('tournament-checkin', { tournamentId:1, matchId:100 })
  const [sa] = await Promise.all([startA,startB])

  // join game room state by rejoining
  a.emit('rejoin-game', { gameId: sa.gameId })
  const snap = await waitFor(a,'game-change', p => p.game?.id===sa.gameId, 3000)
  assert.equal(snap.game.type, 'tournament')
  assert.equal(snap.game.tournament.id, 1)

  const err = waitFor(a,'game-error', p => p.code==='draw_not_allowed', 3000)
  a.emit('offer-draw', { gameId: sa.gameId })
  const e = await err
  assert.equal(e.code, 'draw_not_allowed')
})

test('torneio: settlement da API actualiza os jogadores e emite prémio/avanço', async () => {
  const a = await connect('t1'); const b = await connect('t2')
  a.emit('join', { token:'t1' }); b.emit('join', { token:'t2' })
  await Promise.all([waitFor(a,'joined'), waitFor(b,'joined')])
  await Promise.all([
    waitFor(a,'tournament-match-ready',p=>p.matchId===100,5000),
    waitFor(b,'tournament-match-ready',p=>p.matchId===100,5000),
  ])

  const startA = waitFor(a,'tournament-match-start',p=>p.matchId===100,5000)
  const startB = waitFor(b,'tournament-match-start',p=>p.matchId===100,5000)
  a.emit('tournament-checkin', { tournamentId:1, matchId:100 })
  b.emit('tournament-checkin', { tournamentId:1, matchId:100 })
  const [started] = await Promise.all([startA,startB])

  const settled = waitFor(a, 'game-settled', p => p.tournament?.tournament_id === 1, 5000)
  const wallet = waitFor(a, 'wallet-updated', p => typeof p.balance === 'number', 5000)
  const advanced = waitFor(b, 'tournament-advanced', p => p.tournamentId === 1, 5000)
  a.emit('resign', { gameId: started.gameId })

  const [settlement, balance, outcome] = await Promise.all([settled, wallet, advanced])
  assert.equal(settlement.settlement, 'done')
  assert.equal(settlement.tournament.result, 'eliminated')
  assert.equal(settlement.you.balance, 100)
  assert.equal(balance.balance, 100)
  assert.equal(outcome.prize, 30)
  assert.ok(apiStub.calls.some(c => c.url.includes('/finish')))
})

test('torneio: journal de jogo interrompido recupera finish durável para a API', async () => {
  for (let attempt = 0; attempt < 100 && !apiStub.calls.some((call) => call.url.includes('/api/tournaments?status=in_progress')); attempt += 1) {
    await new Promise((resolve) => setTimeout(resolve, 10))
  }
  await stopOutboxWorker()
  await addJournalEntry({
    gameId: 'interrupted-tournament-game',
    type: 'tournament',
    tournamentId: 1,
    matchId: 100,
    players: {
      white: { id: 10, nickname: 'Ana', identityKey: 'u:10' },
      black: { id: 20, nickname: 'Bruno', identityKey: 'u:20' },
    },
  })
  const recovered = await recoverRankedJournal()
  const finish = getOutboxState().entries.find((entry) => entry.type === 'tournament_finish')

  assert.equal(recovered, 1)
  assert.equal(finish.gameId, 'interrupted-tournament-game')
  assert.equal(finish.tournamentId, 1)
  assert.equal(finish.matchId, 100)
  assert.equal(finish.players.white.id, 10)
  assert.equal(finish.payload.end_reason, 'draw_agreed')
  assert.equal(finish.payload.winner_id, null)
})

test('torneio: falha definitiva no finish fica em dead-letter sem ser anunciada como settlement', async () => {
  for (let attempt = 0; attempt < 100 && !apiStub.calls.some((call) => call.url.includes('/api/internal/tournament-events')); attempt += 1) {
    await new Promise((resolve) => setTimeout(resolve, 10))
  }
  apiStub.setFinishStatus(409)
  await enqueueOutbox({
    type: 'tournament_finish',
    gameId: 'tournament-finish-conflict',
    tournamentId: 1,
    matchId: 100,
    payload: { winner_id: 10, end_reason: 'captured', moves: [], ended_at: new Date().toISOString() },
    players: {
      white: { id: 10, nickname: 'Ana', identityKey: 'u:10' },
      black: { id: 20, nickname: 'Bruno', identityKey: 'u:20' },
    },
  })

  for (let attempt = 0; attempt < 100 && getOutboxState().deadLetter.length === 0; attempt += 1) {
    await new Promise((resolve) => setTimeout(resolve, 10))
  }

  const state = getOutboxState()
  assert.ok(apiStub.calls.some((call) => call.url.includes('/finish')))
  assert.equal(state.entries.length, 0)
  assert.equal(state.deadLetter[0]?.lastStatus, 409)
  await assert.rejects(
    processRankedOutboxEntry(null, {
      type: 'tournament_finish',
      gameId: 'direct-tournament-finish-conflict',
      payload: { winner_id: 10, end_reason: 'captured', moves: [], ended_at: new Date().toISOString() },
    }),
    (error) => error.status === 409,
  )
})

test('torneio: cursor persistente só avança depois de recuperar um evento falhado', async () => {
  for (let attempt = 0; attempt < 100 && !apiStub.calls.some((call) => call.url.includes('/api/internal/tournament-events')); attempt += 1) {
    await new Promise((resolve) => setTimeout(resolve, 10))
  }
  for (let attempt = 0; attempt < 100 && !apiStub.calls.some((call) => call.url.match(/\/api\/tournaments\/1$/)); attempt += 1) {
    await new Promise((resolve) => setTimeout(resolve, 10))
  }
  await new Promise((resolve) => setTimeout(resolve, 30))

  apiStub.setEvents([{ id: 17, tournament_id: 1, type: 'started' }])
  apiStub.failNextDetails(1)
  await runTournamentTick(ioServer)
  assert.equal(tournamentEventCursor(), 0)

  await runTournamentTick(ioServer)
  assert.equal(tournamentEventCursor(), 17)
  const persisted = JSON.parse(await readFile(path.join(stateDir, 'tournament-events-cursor.json'), 'utf8'))
  assert.equal(persisted.lastEventId, 17)
})
