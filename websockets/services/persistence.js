import { config } from './config.js'
import { createGameRecord, finishGameRecord } from './apiClient.js'

const chains = new Map()
const DRAW_REASONS = new Set([
    'draw_agreed',
    'draw_repetition',
    'draw_20_moves',
    'draw_12_move_rule',
])

const delay = (ms) =>
    new Promise((resolve) => {
        const timer = setTimeout(resolve, ms)
        timer.unref?.()
    })

const retry = async (label, action) => {
    for (let attempt = 1; attempt <= config.persistenceAttempts; attempt += 1) {
        try {
            return await action()
        } catch (error) {
            const last = attempt === config.persistenceAttempts
            if (last) {
                console.error(
                    `[Persistence] ${label} failed after ${attempt} attempts: ${error.message}`,
                )
                return null
            }
            await delay(config.persistenceRetryDelayMs * 2 ** (attempt - 1))
        }
    }
    return null
}

const hasRegisteredPlayer = (game) =>
    Boolean(game.white?.id || game.black?.id)

const botGameHuman = (game) => {
    if (game?.type !== 'bot') return null
    if (game.white?.isBot) return { color: 'white', human: game.black, bot: game.white }
    if (game.black?.isBot) return { color: 'black', human: game.white, bot: game.black }
    return null
}

const enqueue = (game, label, action) => {
    const previous = chains.get(game.id) ?? Promise.resolve()
    const next = previous.then(() => retry(label, action))
    chains.set(game.id, next)
    next.finally(() => {
        if (chains.get(game.id) === next) chains.delete(game.id)
    })
    return next
}

export const persistGameStart = (game) => {
    if (game?.type === 'tournament') {
        return Promise.resolve(null) // created by tournament coordinator via internal API
    }
    if (game?.type === 'bot') {
        const info = botGameHuman(game)
        const human = info?.human
        if (!human?.id) return Promise.resolve(null) // guests never persisted
        return enqueue(game, `create game ${game.id}`, () =>
            createGameRecord({
                uuid: game.id,
                type: 'B',
                player1_id: game.white?.id ?? null,
                player2_id: game.black?.id ?? null,
                bot_level: game.botLevel ?? info?.bot?.botLevel ?? 1,
                is_public: game.isPublic !== false,
            }),
        )
    }

    if (!hasRegisteredPlayer(game)) return Promise.resolve(null)

    return enqueue(game, `create game ${game.id}`, () =>
        createGameRecord({
            uuid: game.id,
            type: 'C',
            player1_id: game.white?.id ?? null,
            player2_id: game.black?.id ?? null,
            bot_level: null,
            is_public: game.isPublic !== false,
        }),
    )
}

const movesForPersistence = (game) =>
    game.history.map((move) => ({
        from: move.path[0],
        to: move.path[move.path.length - 1],
        path: [...move.path],
        captured: [...move.captured],
        color: move.color,
    }))

const countColor = (game, color) =>
    game.history.filter((move) => move.color === color).length

/**
 * Build the finish payload or explain why the API cannot represent the result.
 * Ranked games always have two registered players, but "both abandoned" has no
 * draw end_reason in the API. The closest supported representation is a
 * draw_agreed result so the entries are refunded; the in-memory reason stays
 * "abandoned" for the players. Documented as an API gap in the Phase 11 report.
 */
export const buildFinishPayload = (game) => {
    if (!hasRegisteredPlayer(game)) {
        return { payload: null, problem: 'no_registered_player' }
    }

    const winner = game.winner ? game[game.winner] : null

    if (winner && winner.id === null) {
        return { payload: null, problem: 'guest_winner' }
    }

    let endReason = game.endReason
    if (!winner && !DRAW_REASONS.has(endReason)) {
        if ((game.type === 'ranked' || game.type === 'tournament') && endReason === 'abandoned') {
            endReason = 'draw_agreed'
        } else {
            return { payload: null, problem: 'winnerless' }
        }
    }

    return {
        payload: {
            winner_id: winner?.id ?? null,
            end_reason: endReason,
            moves: movesForPersistence(game),
            player1_moves: countColor(game, 'white'),
            player2_moves: countColor(game, 'black'),
            ended_at: game.endedAt,
        },
        problem: null,
    }
}

export const persistGameFinish = (game) => {
    const { payload, problem } = buildFinishPayload(game)

    if (!payload) {
        if (problem === 'guest_winner') {
            console.warn(
                `[Persistence] Game ${game.id}: API cannot store a guest winner against a registered player; finish not sent.`,
            )
        } else if (problem === 'winnerless') {
            console.warn(
                `[Persistence] Game ${game.id}: API requires a draw reason when winner_id is null (${game.endReason}); finish not sent.`,
            )
        }
        return Promise.resolve(null)
    }

    return enqueue(game, `finish game ${game.id}`, () =>
        finishGameRecord(game.id, payload),
    )
}

export const resetPersistence = () => {
    chains.clear()
}
