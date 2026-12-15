import { findAllCaptureMoves, otherColor, pieceAt } from './checkers.js'
import { getLegalMoves } from './game.js'

const cloneBoard = (board) => board.map((cell) => (cell ? { ...cell } : null))

const applyMoveToBoard = (board, move, turn) => {
    const next = cloneBoard(board)
    const moving = pieceAt(board, move.path[0])
    if (!moving) return { board: next, turn: otherColor(turn) }
    next[move.path[0] - 1] = null
    for (const square of move.captured ?? []) next[square - 1] = null
    const landing = move.path[move.path.length - 1]
    next[landing - 1] = { color: moving.color, king: Boolean(moving.king || move.promotes) }
    return { board: next, turn: otherColor(turn) }
}

const landingSquare = (move) => move.path[move.path.length - 1]

const isSafeLanding = (game, move) => {
    // Approximate: after our move, can an enemy capture take the moved piece?
    // Cheap check: see if any enemy capture jumps over the landing square.
    const applied = applyMoveToBoard(game.board, move, game.turn)
    const enemy = applied.turn
    const captures = findAllCaptureMoves(applied.board, enemy)
    const landing = landingSquare(move)
    return !captures.some((capture) => (capture.captured ?? []).includes(landing))
}

const pickRandom = (moves, random) => moves[Math.floor(random() * moves.length)]

/**
 * Choose a legal move for the current turn.
 * Returns a path array (copy) or null when there are no legal moves.
 * Never mutates the game and never returns an illegal move.
 */
export const chooseMove = (game, level = 1, random = Math.random) => {
    const legal = getLegalMoves(game)
    if (!Array.isArray(legal) || legal.length === 0) return null
    if (legal.length === 1) return [...legal[0].path]

    const normalizedLevel = Number(level) === 2 ? 2 : 1
    if (normalizedLevel === 1) {
        return [...pickRandom(legal, random).path]
    }

    // Level 2: ~10% random to keep it beatable.
    if (random() < 0.1) {
        return [...pickRandom(legal, random).path]
    }

    let best = [...legal]
    const maxCaptured = Math.max(...best.map((move) => (move.captured?.length ?? 0)))
    best = best.filter((move) => (move.captured?.length ?? 0) === maxCaptured)

    const promoting = best.filter((move) => Boolean(move.promotes))
    if (promoting.length > 0) best = promoting

    const safe = best.filter((move) => isSafeLanding(game, move))
    if (safe.length > 0) best = safe

    return [...pickRandom(best, random).path]
}

export const botNickname = (level) => (Number(level) === 2 ? 'Bot Normal' : 'Bot Fácil')

export const isBotPlayer = (player) => Boolean(player && player.isBot)
