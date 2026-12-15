import { enqueueOutbox } from './outbox.js'
import { buildFinishPayload } from './persistence.js'
import { getGame, setSettlementData } from '../state/game.js'
import { socketsFor, identityKeyForUser } from '../state/connection.js'
import { tournamentState } from '../state/tournaments.js'
import { removeJournalEntry } from './journal.js'
import { finishGameRecord } from './apiClient.js'

const toId = (value) => (value === null || value === undefined ? null : String(value))

const prizesFor = (settlement) => {
    const tournament = settlement?.tournament ?? {}
    const rows = Array.isArray(settlement?.tournament_prizes)
        ? settlement.tournament_prizes
        : Array.isArray(tournament.tournament_prizes)
            ? tournament.tournament_prizes
            : []
    const map = new Map()
    for (const row of rows) {
        const id = toId(row?.user_id)
        if (!id) continue
        map.set(id, (map.get(id) ?? 0) + (Number(row?.amount) || 0))
    }
    return map
}

/**
 * Emit player-specific tournament outcomes using the API settlement as the
 * single source of truth. Never calculates prizes or advances the bracket.
 */
export const emitTournamentOutcome = (io, { tournamentId, players, settlement = {}, gameId = null }) => {
    if (!tournamentId || !players) return

    const tournament = settlement?.tournament ?? {}
    const winnerId = settlement?.winner_id ?? tournament.match_winner_id ?? tournament.champion_id ?? null
    const prizes = prizesFor(settlement)
    const resultFromPlayer1 = tournament.result ?? null
    const isFinal = tournament.status === 'finished' || resultFromPlayer1 === 'champion'

    for (const color of ['white', 'black']) {
        const player = players[color]
        if (!player?.id) continue

        const identityKey = player.identityKey ?? identityKeyForUser(player.id)
        if (!identityKey) continue

        let ownResult = resultFromPlayer1 === 'rematch'
            ? 'rematch'
            : toId(player.id) === toId(winnerId)
                ? (isFinal ? 'champion' : 'advanced')
                : (winnerId === null ? 'unknown' : 'eliminated')

        if (resultFromPlayer1 === 'rematch') ownResult = 'rematch'

        const prize = prizes.get(toId(player.id)) ?? 0
        const common = {
            tournamentId: Number(tournamentId),
            matchId: tournament.match_id ?? null,
            gameId,
            prize,
            round: tournament.round ?? null,
            rematchCount: tournament.rematch_count ?? null,
        }

        let event = null
        let payload = null
        if (ownResult === 'advanced') {
            event = 'tournament-advanced'
            payload = { ...common }
        } else if (ownResult === 'eliminated' && !isFinal) {
            event = 'tournament-eliminated'
            payload = { ...common }
        } else if (ownResult === 'champion' || (ownResult === 'eliminated' && isFinal)) {
            event = 'tournament-finished'
            const champion = players.white?.id && toId(players.white.id) === toId(winnerId)
                ? players.white
                : players.black
            payload = {
                tournamentId: Number(tournamentId),
                champion: { nickname: champion?.nickname ?? 'Campeão' },
                youAreChampion: ownResult === 'champion',
                prize,
            }
        }

        if (!event) continue

        for (const socketId of socketsFor(identityKey)) {
            const socket = io?.sockets?.sockets?.get(socketId)
            if (socket) socket.emit(event, payload)
        }
    }

    if (isFinal) {
        const tid = String(tournamentId)
        tournamentState.byId.set(tid, {
            ...(tournamentState.byId.get(tid) ?? {}),
            finishedNotified: true,
        })
    }
}

/**
 * Turn the API finish response into the same per-player shape used by ranked
 * games, enriched with the tournament block consumed by the frontend.
 */
export const emitTournamentSettlement = (io, gameId, body, fallbackGame = null) => {
    const game = fallbackGame ?? getGame(gameId)
    if (!game || game.type !== 'tournament') return null

    const settlement = body?.settlement ?? {}
    const tournament = settlement?.tournament ?? {}
    const rankChanges = new Map(
        (Array.isArray(settlement?.rank_changes) ? settlement.rank_changes : []).map((change) => [change?.side, change]),
    )
    const balances = new Map(
        (Array.isArray(settlement?.balances) ? settlement.balances : []).map((row) => [toId(row?.user_id), Number(row?.balance) || 0]),
    )
    const prizes = prizesFor(settlement)

    const players = {}
    for (const color of ['white', 'black']) {
        const player = game[color] ?? {}
        const side = color === 'white' ? 'player1' : 'player2'
        const change = rankChanges.get(side) ?? null
        const id = toId(player?.id)
        const prize = prizes.get(id) ?? 0
        const resultFromPlayer1 = tournament.result ?? 'unknown'
        let result = resultFromPlayer1
        if (resultFromPlayer1 !== 'rematch') {
            const matchWinnerId = settlement?.winner_id ?? tournament.match_winner_id ?? tournament.champion_id
            result = toId(player?.id) === toId(matchWinnerId)
                ? (tournament.status === 'finished' ? 'champion' : 'advanced')
                : (settlement?.winner_id === null || settlement?.winner_id === undefined ? 'unknown' : 'eliminated')
        }

        players[color] = {
            id: player?.id ?? null,
            nickname: player?.nickname ?? 'Jogador',
            rankBefore: change?.before ?? null,
            rankAfter: change?.after ?? null,
            delta: change?.delta ?? 0,
            prize,
            refund: 0,
            balance: balances.has(id) ? balances.get(id) : null,
            result,
        }
    }

    const tournamentPayload = {
        tournament_id: tournament.tournament_id ?? game.tournament?.id ?? null,
        match_id: tournament.match_id ?? game.tournament?.matchId ?? null,
        status: tournament.status ?? null,
        champion_id: tournament.champion_id ?? null,
        round: tournament.round ?? game.tournament?.round ?? null,
        rematch_count: tournament.rematch_count ?? game.tournament?.rematchCount ?? null,
        result: tournament.result ?? 'unknown',
        tournament_prizes: tournament.tournament_prizes ?? settlement?.tournament_prizes ?? [],
    }

    const data = {
        players,
        prize: Number(settlement?.prize) || 0,
        winnerId: settlement?.winner_id ?? null,
        winnerNickname: settlement?.winner_nickname ?? null,
    }

    setSettlementData(game, data)

    for (const color of ['white', 'black']) {
        const player = players[color]
        const identityKey = game[color]?.identityKey ?? (game[color]?.id ? identityKeyForUser(game[color].id) : null)
        if (!identityKey) continue

        const payload = {
            gameId,
            settlement: 'done',
            type: 'tournament',
            tournament: { ...tournamentPayload, result: player.result },
            prize: player.prize,
            refund: player.refund,
            players: {
                white: {
                    rankBefore: players.white.rankBefore,
                    rankAfter: players.white.rankAfter,
                    delta: players.white.delta,
                    prize: players.white.prize,
                    refund: players.white.refund,
                    result: players.white.result,
                },
                black: {
                    rankBefore: players.black.rankBefore,
                    rankAfter: players.black.rankAfter,
                    delta: players.black.delta,
                    prize: players.black.prize,
                    refund: players.black.refund,
                    result: players.black.result,
                },
            },
            you: { color, ...player, balance: player.balance },
            balance: player.balance,
        }

        for (const socketId of socketsFor(identityKey)) {
            const socket = io?.sockets?.sockets?.get(socketId)
            if (!socket) continue
            socket.emit('game-settled', payload)
            if (player.balance !== null) socket.emit('wallet-updated', { balance: player.balance })
        }
    }

    emitTournamentOutcome(io, {
        tournamentId: tournamentPayload.tournament_id ?? game.tournament?.id,
        players: game,
        settlement,
        gameId,
    })

    return data
}

/**
 * Durable tournament finish: journal -> outbox -> API -> player settlement.
 * The journal entry is only removed after the outbox record is persisted.
 */
export const enqueueTournamentFinish = async (game) => {
    const { payload, problem } = buildFinishPayload(game)
    if (!payload) {
        console.warn(`[Tournament] Finish ${game.id} not enqueued: ${problem}`)
        await removeJournalEntry(game.id)
        return false
    }

    await enqueueOutbox({
        type: 'tournament_finish',
        gameId: game.id,
        payload,
        players: {
            white: {
                id: game.white?.id ?? null,
                nickname: game.white?.nickname ?? 'Jogador',
                identityKey: game.white?.identityKey ?? null,
            },
            black: {
                id: game.black?.id ?? null,
                nickname: game.black?.nickname ?? 'Jogador',
                identityKey: game.black?.identityKey ?? null,
            },
        },
        tournamentId: game.tournament?.id ?? null,
        matchId: game.tournament?.matchId ?? null,
        reason: 'game_over',
    })
    await removeJournalEntry(game.id)
    return true
}

/**
 * Outbox processor for tournament finishes. Definitive 404/409 means the API
 * already stored the result, so the entry is a no-op instead of a dead-letter.
 */
export const processTournamentFinish = async (io, entry) => {
    const body = await finishGameRecord(entry.gameId, entry.payload)
    const game = getGame(entry.gameId)
    const fallbackGame = game ?? (entry.players ? {
        id: entry.gameId,
        type: 'tournament',
        white: {
            ...entry.players.white,
            identityKey: entry.players.white?.identityKey ?? identityKeyForUser(entry.players.white?.id),
        },
        black: {
            ...entry.players.black,
            identityKey: entry.players.black?.identityKey ?? identityKeyForUser(entry.players.black?.id),
        },
        tournament: {
            id: entry.tournamentId ?? null,
            matchId: entry.matchId ?? null,
        },
    } : null)
    emitTournamentSettlement(io, entry.gameId, body, fallbackGame)

    if (fallbackGame) {
        const tournamentId = entry.tournamentId ?? fallbackGame.tournament?.id
        if (tournamentId) {
            const { notifyTournamentGameFinished } = await import('../events/tournament.js')
            await notifyTournamentGameFinished(io, { ...fallbackGame, tournament: { id: Number(tournamentId) } })
        }
    }

    return { ok: true }
}
