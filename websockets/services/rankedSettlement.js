import { cancelGameRecord, finishGameRecord } from './apiClient.js'
import { buildFinishPayload } from './persistence.js'
import { enqueueOutbox } from './outbox.js'
import { addJournalEntry, initJournal, journalEntries, removeJournalEntry } from './journal.js'
import { getGame, playerIdentityKey, setSettlementData } from '../state/game.js'
import { socketsFor } from '../state/connection.js'

const playerRecord = (player) => ({
    id: player?.id ?? null,
    nickname: player?.nickname ?? 'Jogador',
    identityKey: playerIdentityKey(player),
})

export const rankedPlayersFromGame = (game) => ({
    white: playerRecord(game.white),
    black: playerRecord(game.black),
})

export const journalRankedGame = async (game) => {
    await addJournalEntry({
        gameId: game.id,
        players: rankedPlayersFromGame(game),
        entryFee: game.entryFee ?? 0,
    })
}

const buildCancelEntry = ({ gameId, players, entryFee, reason }) => ({
    type: 'cancel',
    gameId,
    payload: null,
    players,
    entryFee: Math.max(0, Math.round(Number(entryFee) || 0)),
    prize: 0,
    reason: reason ?? 'cancelled',
})

export const enqueueRankedCancel = async ({ gameId, players, entryFee, reason }) => {
    const entry = await enqueueOutbox(buildCancelEntry({ gameId, players, entryFee, reason }))
    await removeJournalEntry(gameId)
    return entry
}

export const enqueueRankedFinish = async (game) => {
    const { payload, problem } = buildFinishPayload(game)

    if (!payload) {
        console.error(
            `[Ranked] Game ${game.id}: cannot build a finish payload (${problem}); cancelling and refunding instead.`,
        )
        return enqueueRankedCancel({
            gameId: game.id,
            players: rankedPlayersFromGame(game),
            entryFee: game.entryFee,
            reason: 'unrepresentable_result',
        })
    }

    const entry = await enqueueOutbox({
        type: 'finish',
        gameId: game.id,
        payload,
        players: rankedPlayersFromGame(game),
        entryFee: game.entryFee ?? 0,
        prize: game.prize ?? 0,
        winner: game.winner ?? null,
        reason: game.endReason ?? null,
    })
    // The durable outbox write is the commit point: only then may the journal
    // stop treating this game as in progress.
    await removeJournalEntry(game.id)
    return entry
}

export const recoverRankedJournal = async () => {
    await initJournal()
    const interrupted = journalEntries()
    for (const item of interrupted) {
        if (item.type === 'tournament') {
            await enqueueOutbox({
                type: 'tournament_finish',
                gameId: item.gameId,
                payload: {
                    winner_id: null,
                    end_reason: 'draw_agreed',
                    moves: [],
                    player1_moves: 0,
                    player2_moves: 0,
                    ended_at: new Date().toISOString(),
                },
                tournamentId: item.tournamentId ?? null,
                matchId: item.matchId ?? null,
                players: item.players ?? null,
                reason: 'server_restart',
            })
            await removeJournalEntry(item.gameId)
            continue
        }
        await enqueueOutbox({
            type: 'cancel',
            gameId: item.gameId,
            payload: null,
            players: item.players,
            entryFee: item.entryFee ?? 0,
            prize: 0,
            reason: 'server_restart',
        })
        await removeJournalEntry(item.gameId)
    }
    if (interrupted.length > 0) {
        console.warn(
            `[Ranked/Tournament] Recovered ${interrupted.length} interrupted game(s) from the journal; refunds/finishes queued.`,
        )
    }
    return interrupted.length
}

const toId = (value) => (value === null || value === undefined ? null : String(value))

const mapSettlement = (entry, settlement = {}) => {
    const prize = Math.max(0, Number(settlement.prize) || 0)
    const winnerId = settlement.winner_id ?? null
    const rankChanges = new Map(
        (Array.isArray(settlement.rank_changes) ? settlement.rank_changes : []).map((change) => [
            change.side,
            change,
        ]),
    )
    const refunds = new Map(
        (Array.isArray(settlement.refunds) ? settlement.refunds : []).map((refund) => [
            toId(refund.user_id),
            Number(refund.amount) || 0,
        ]),
    )
    const balances = new Map(
        (Array.isArray(settlement.balances) ? settlement.balances : []).map((balance) => [
            toId(balance.user_id),
            Number(balance.balance) || 0,
        ]),
    )

    const players = {}

    for (const color of ['white', 'black']) {
        const player = entry.players?.[color] ?? {}
        const side = color === 'white' ? 'player1' : 'player2'
        const change = rankChanges.get(side) ?? null
        const id = toId(player.id)
        players[color] = {
            id: player.id ?? null,
            nickname: player.nickname ?? 'Jogador',
            rankBefore: change?.before ?? null,
            rankAfter: change?.after ?? null,
            delta: change?.delta ?? 0,
            prize: winnerId !== null && id === toId(winnerId) ? prize : 0,
            refund: refunds.get(id) ?? 0,
            balance: balances.has(id) ? balances.get(id) : null,
        }
    }

    return {
        players,
        prize,
        winnerId,
        winnerNickname: settlement.winner_nickname ?? null,
    }
}

const publicPlayerSettlement = (player) => ({
    rankBefore: player.rankBefore,
    rankAfter: player.rankAfter,
    delta: player.delta,
    prize: player.prize,
    refund: player.refund,
})

const emitToPlayers = (io, entry, data) => {
    for (const color of ['white', 'black']) {
        const player = entry.players?.[color]
        const identityKey = player?.identityKey
        if (!identityKey) continue

        const own = data.players[color]
        const payload = {
            gameId: entry.gameId,
            settlement: 'done',
            prize: own.prize,
            refund: own.refund,
            players: {
                white: publicPlayerSettlement(data.players.white),
                black: publicPlayerSettlement(data.players.black),
            },
            you: { color, ...publicPlayerSettlement(own), balance: own.balance },
            balance: own.balance,
        }

        for (const socketId of socketsFor(identityKey)) {
            const socket = io?.sockets?.sockets?.get(socketId)
            if (!socket) continue
            socket.emit('game-settled', payload)
            if (own.balance !== null) {
                socket.emit('wallet-updated', { balance: own.balance })
            }
        }
    }
}

export const emitWalletUpdates = (io, players, balances) => {
    if (!Array.isArray(balances)) return
    const balancesByUser = new Map(balances.map((item) => [toId(item?.user_id), Number(item?.balance)]))

    for (const color of ['white', 'black']) {
        const player = players?.[color]
        const balance = balancesByUser.get(toId(player?.id))
        if (!player?.identityKey || !Number.isFinite(balance)) continue

        for (const socketId of socketsFor(player.identityKey)) {
            const socket = io?.sockets?.sockets?.get(socketId)
            socket?.emit('wallet-updated', { balance })
        }
    }
}

/**
 * Processor for the durable outbox. Must never throw for a definitive success
 * or a no-op (404/409 on cancel); anything else is retried with backoff.
 */
export const processRankedOutboxEntry = async (io, entry) => {
    if (entry.type === 'tournament_finish') {
        const { processTournamentFinish } = await import('./tournamentSettlement.js')
        return processTournamentFinish(io, entry)
    }

    if (entry.type === 'tournament_walkover') {
        const { reportWalkover } = await import('./tournaments.js')
        const { emitTournamentOutcome } = await import('./tournamentSettlement.js')
        const res = await reportWalkover(entry.tournamentId, entry.matchId, entry.winnerId)
        if (!res.ok) {
            const err = new Error(`walkover_failed_${res.status}`)
            err.status = res.status
            err.data = res.data
            throw err
        }
        const settlement = res.data?.data?.settlement ?? res.data?.settlement ?? {}
        emitTournamentOutcome(io, {
            tournamentId: entry.tournamentId,
            players: entry.players ?? null,
            settlement,
        })
        const { notifyTournamentWalkoverApplied } = await import('../events/tournament.js')
        await notifyTournamentWalkoverApplied(io, entry.tournamentId)
        return { ok: true }
    }

    if (entry.type === 'finish') {
        try {
            const body = await finishGameRecord(entry.gameId, entry.payload)
            const data = mapSettlement(entry, body?.settlement ?? {})

            const game = getGame(entry.gameId)
            if (game) setSettlementData(game, data)

            emitToPlayers(io, entry, data)
            return { ok: true }
        } catch (error) {
            // 200 idempotent is handled by success path. A 409 means the API says
            // the game is not in a finishable state (I/PE) or was cancelled/ended in
            // a conflicting way; 404 means missing. Both need manual review because
            // money may be stuck.
            if (error?.status === 409 || error?.status === 404) {
                console.error(
                    `[Ranked] Finish ${entry.gameId} returned ${error.status}; manual review required.`,
                    error.data ?? error.message,
                )
                throw error // outbox dead-letters definitive failures
            }
            throw error
        }
    }

    if (entry.type === 'cancel') {
        try {
            const body = await cancelGameRecord(entry.gameId)
            emitWalletUpdates(io, entry.players, body?.settlement?.balances)
        } catch (error) {
            // Nothing was charged if the game does not exist; an ended game is
            // already settled and must not be refunded again.
            if (error?.status === 404 || error?.status === 409) return { ok: true }
            throw error
        }
        return { ok: true }
    }

    console.error(`[Ranked] Unknown outbox entry type: ${entry.type}`)
    return { ok: true }
}
