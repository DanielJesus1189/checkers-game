import { randomUUID } from 'node:crypto'
import { performance } from 'node:perf_hooks'

import {
    classifyMoveError,
    createBoard,
    findAllCaptureMoves,
    findLegalMoves,
    otherColor,
    pieceAt,
} from './checkers.js'

export { createBoard, coordsToSquare, squareToCoords } from './checkers.js'

export const games = new Map()
let gameFactory = null
let timeoutHandler = null

const timestamp = () => new Date().toISOString()

const cloneBoard = (board) =>
    board.map((cell) => (cell ? { color: cell.color, king: cell.king } : null))

const positionKey = (board, turn) => {
    const placement = board
        .map((cell) => (cell ? `${cell.color === 'white' ? 'w' : 'b'}${cell.king ? 'K' : 'P'}` : '.'))
        .join('')
    return `${turn}|${placement}`
}

const material = (board) => {
    const counts = { white: { pawns: 0, kings: 0 }, black: { pawns: 0, kings: 0 } }
    for (const cell of board) {
        if (!cell) continue
        const key = cell.king ? 'kings' : 'pawns'
        counts[cell.color][key] += 1
    }
    return counts
}

const threeVsOne = (board) => {
    const counts = material(board)
    const whiteOnlyKings = counts.white.pawns === 0
    const blackOnlyKings = counts.black.pawns === 0
    if (whiteOnlyKings && blackOnlyKings) {
        if (counts.white.kings === 3 && counts.black.kings === 1) return { color: 'white' }
        if (counts.black.kings === 3 && counts.white.kings === 1) return { color: 'black' }
    }
    return null
}

const initialTwelveMove = (board) => {
    const situation = threeVsOne(board)
    return situation ? { color: situation.color, moves: 0 } : null
}

const validatePath = (path) => {
    if (!Array.isArray(path) || path.length < 2) return false
    for (const square of path) {
        if (!Number.isInteger(square) || square < 1 || square > 32) return false
    }
    return path[0] !== path[1]
}

const samePath = (left, right) => {
    if (left.length !== right.length) return false
    return left.every((square, index) => square === right[index])
}

const toHistoryMove = (move, color) => ({
    color,
    path: [...move.path],
    captured: [...move.captured],
    promotes: move.promotes,
})

const outcomeFor = (game) => {
    const winner = otherColor(game.turn)
    const ownPieces = game.board.filter((cell) => cell && cell.color === game.turn).length
    if (ownPieces === 0) return { winner, reason: 'captured' }
    if (findLegalMoves(game.board, game.turn).length === 0) return { winner, reason: 'blocked' }

    const key = positionKey(game.board, game.turn)
    if ((game.repetition[key] ?? 1) >= 3) {
        return { winner: null, reason: 'draw_repetition' }
    }
    if (game.twelveMove && game.twelveMove.moves >= 12) {
        return { winner: null, reason: 'draw_12_move_rule' }
    }
    if (game.quietPlies >= 40) {
        return { winner: null, reason: 'draw_20_moves' }
    }
    return null
}

const clearClockTimer = (game) => {
    if (game.clock?.timer) {
        clearTimeout(game.clock.timer)
        game.clock.timer = null
    }
}

const finish = (game, outcome) => {
    clearClockTimer(game)
    if (game.clock) game.clock.startedAt = null
    game.status = 'ended'
    game.complete = true
    game.winner = outcome.winner ?? null
    game.endReason = outcome.reason
    game.endedAt = timestamp()
    if (game.type === 'ranked' && game.settlement !== 'done') {
        game.settlement = 'pending'
    }
}

/**
 * End a game from outside the move flow (resign, draw agreement, abandonment).
 * Returns false when the game had already ended.
 */
export const endGame = (game, { winner = null, reason }) => {
    if (!game || game.status === 'ended' || !reason) return false
    finish(game, { winner, reason })
    return true
}

/**
 * Charge the elapsed time to the player whose clock is running, then stop
 * counting until the next turn begins.
 */
const chargeClock = (game) => {
    if (!game.clock || game.clock.startedAt === null) return
    const elapsed = performance.now() - game.clock.startedAt
    const color = game.turn
    game.clock.remaining[color] = Math.max(0, game.clock.remaining[color] - elapsed)
    game.clock.startedAt = null
}

const isBotTurn = (game) => Boolean(game?.[game.turn]?.isBot)

const scheduleClock = (game) => {
    clearClockTimer(game)
    if (game.status !== 'playing' || !game.clock) return
    if (isBotTurn(game)) return

    const remaining = Math.max(0, game.clock.remaining[game.turn] ?? 0)
    const timer = setTimeout(() => {
        game.clock.timer = null
        if (game.status !== 'playing') return
        game.clock.remaining[game.turn] = 0
        endGame(game, { winner: otherColor(game.turn), reason: 'timeout' })
        if (typeof timeoutHandler === 'function') timeoutHandler(game)
    }, Math.min(remaining, 2_147_483_647))

    timer.unref?.()
    game.clock.timer = timer
}

export const startTurnClock = (game) => {
    if (game.status !== 'playing' || !game.clock) return
    if (isBotTurn(game)) {
        game.clock.startedAt = null
        return
    }
    game.clock.startedAt = performance.now()
    scheduleClock(game)
}

/**
 * Remaining milliseconds per colour, with the side to move already charged for
 * the time elapsed since the turn began.
 */
export const remainingClocks = (game) => {
    if (!game.clock) return { whiteMs: 0, blackMs: 0 }
    const elapsed =
        game.clock.startedAt === null ? 0 : performance.now() - game.clock.startedAt
    const adjust = (color) =>
        Math.max(0, Math.round(game.clock.remaining[color] - (game.turn === color ? elapsed : 0)))
    return { whiteMs: adjust('white'), blackMs: adjust('black') }
}

const applyMoveToGame = (game, move) => {
    chargeClock(game)

    const movingPiece = pieceAt(game.board, move.path[0])
    const previousTurn = game.turn
    const previousTwelveMove = game.twelveMove
    const previousSituation = threeVsOne(game.board)
    const origin = move.path[0]
    const last = move.path[move.path.length - 1]

    game.board[origin - 1] = null
    for (const square of move.captured) game.board[square - 1] = null
    game.board[last - 1] = {
        color: movingPiece.color,
        king: movingPiece.king || move.promotes,
    }

    game.turn = otherColor(previousTurn)
    game.moves += 1
    game.quietPlies = !movingPiece.king || move.captured.length > 0 ? 0 : game.quietPlies + 1

    const key = positionKey(game.board, game.turn)
    game.repetition[key] = (game.repetition[key] ?? 0) + 1

    const situation = threeVsOne(game.board)
    if (situation) {
        let moves = 0
        if (previousSituation && previousSituation.color === situation.color) {
            moves =
                previousTwelveMove?.color === situation.color ? previousTwelveMove.moves : 0
            if (previousTurn === situation.color) moves += 1
        }
        game.twelveMove = { color: situation.color, moves }
    } else {
        game.twelveMove = null
    }

    const historyMove = toHistoryMove(move, previousTurn)
    game.history.push(historyMove)

    const outcome = outcomeFor(game)
    if (outcome) {
        finish(game, outcome)
    } else {
        startTurnClock(game)
    }

    return historyMove
}

/**
 * Create a waiting game. The optional board, turn, clock and colour are used by
 * tests and by the lobby (colour choice). Production callers omit board/turn.
 * The game is seated and started by joinGame.
 */
export const createGame = (
    creator,
    { board = createBoard(), turn = 'white', clockMs = 600_000, color = 'white', isPublic = true } = {},
) => {
    if (!Array.isArray(board) || board.length !== 32) {
        throw new RangeError('board must have 32 cells')
    }
    if (turn !== 'white' && turn !== 'black') {
        throw new RangeError('turn must be white or black')
    }
    if (color !== 'white' && color !== 'black') {
        throw new RangeError('color must be white or black')
    }

    const game = {
        id: randomUUID(),
        type: 'casual',
        creator,
        creatorColor: color,
        player1: creator,
        player2: null,
        white: color === 'white' ? creator : null,
        black: color === 'black' ? creator : null,
        isPublic: isPublic !== false,
        board: cloneBoard(board),
        turn,
        winner: null,
        status: 'waiting',
        endReason: null,
        started: false,
        complete: false,
        entryFee: 0,
        prize: 0,
        settlement: 'none',
        settlementData: null,
        moves: 0,
        history: [],
        quietPlies: 0,
        repetition: { [positionKey(board, turn)]: 1 },
        twelveMove: initialTwelveMove(board),
        beganAt: null,
        endedAt: null,
        createdAt: timestamp(),
        clock: {
            initialMs: clockMs,
            remaining: { white: clockMs, black: clockMs },
            startedAt: null,
            timer: null,
        },
        drawOffer: null,
        drawCooldowns: { white: 0, black: 0 },
        announced: false,
    }

    games.set(game.id, game)
    return game
}

/**
 * Create a bot game that is immediately playable. The bot seat has no
 * identityKey and never owns money/rank. The human clock runs normally; the
 * bot's "thinking" is handled by the event layer.
 */
export const createBotGame = (
    human,
    bot,
    { clockMs = 600_000, humanColor = 'white', isPublic = true } = {},
) => {
    if (!human?.identityKey) {
        throw new RangeError('bot games require a human player')
    }
    if (!bot?.isBot) {
        throw new RangeError('bot games require a bot seat')
    }
    if (humanColor !== 'white' && humanColor !== 'black') {
        throw new RangeError('humanColor must be white or black')
    }

    const board = createBoard()
    const white = humanColor === 'white' ? human : bot
    const black = humanColor === 'black' ? human : bot

    const game = {
        id: randomUUID(),
        type: 'bot',
        isPublic: isPublic !== false,
        creator: human,
        creatorColor: humanColor,
        player1: white,
        player2: black,
        white,
        black,
        board: cloneBoard(board),
        turn: 'white',
        winner: null,
        status: 'playing',
        endReason: null,
        started: true,
        complete: false,
        entryFee: 0,
        prize: 0,
        botLevel: bot.botLevel ?? 1,
        settlement: 'none',
        settlementData: null,
        moves: 0,
        history: [],
        quietPlies: 0,
        repetition: { [positionKey(board, 'white')]: 1 },
        twelveMove: initialTwelveMove(board),
        beganAt: timestamp(),
        endedAt: null,
        createdAt: timestamp(),
        clock: {
            initialMs: clockMs,
            remaining: { white: clockMs, black: clockMs },
            startedAt: null,
            timer: null,
        },
        drawOffer: null,
        drawCooldowns: { white: 0, black: 0 },
        announced: false,
    }

    games.set(game.id, game)
    startTurnClock(game)
    return game
}

/**
 * Create a ranked game with both seats filled but not playable yet. The API
 * must confirm that both entry fees were charged before startRankedGame is
 * called; until then every move is rejected with game_not_started.
 */
export const createRankedGame = (playerA, playerB, { clockMs = 600_000, entryFee = 0 } = {}) => {
    if (!playerA?.id || !playerB?.id || playerA.id === playerB.id) {
        throw new RangeError('ranked games require two different registered players')
    }

    const white = Math.random() < 0.5 ? playerA : playerB
    const black = white === playerA ? playerB : playerA
    const board = createBoard()

    const game = {
        id: randomUUID(),
        type: 'ranked',
        isPublic: true,
        creator: white,
        creatorColor: 'white',
        player1: white,
        player2: black,
        white,
        black,
        board: cloneBoard(board),
        turn: 'white',
        winner: null,
        status: 'starting',
        endReason: null,
        started: false,
        complete: false,
        entryFee: Math.max(0, Math.round(Number(entryFee) || 0)),
        prize: Math.max(0, Math.round(Number(entryFee) || 0)) * 2,
        settlement: 'none',
        settlementData: null,
        moves: 0,
        history: [],
        quietPlies: 0,
        repetition: { [positionKey(board, 'white')]: 1 },
        twelveMove: initialTwelveMove(board),
        beganAt: null,
        endedAt: null,
        createdAt: timestamp(),
        clock: {
            initialMs: clockMs,
            remaining: { white: clockMs, black: clockMs },
            startedAt: null,
            timer: null,
        },
        drawOffer: null,
        drawCooldowns: { white: 0, black: 0 },
        announced: false,
    }

    games.set(game.id, game)
    return game
}

/**
 * Transition a ranked game from "starting" to "playing" after the API confirmed
 * both charges. Colours are assigned by createRankedGame.
 */
export const startRankedGame = (game) => {
    if (!game || game.status !== 'starting') return false
    game.status = 'playing'
    game.started = true
    game.beganAt = timestamp()
    startTurnClock(game)
    return true
}

export const setSettlementData = (game, data) => {
    if (!game) return
    game.settlement = 'done'
    game.settlementData = data
}

/**
 * Injectable game factory used by integration tests to set up positions without
 * exposing an initial-board event to clients.
 */
export const setGameFactory = (factory) => {
    gameFactory = typeof factory === 'function' ? factory : null
}

export const buildGame = (creator, options = {}) =>
    gameFactory ? gameFactory(creator, options) : createGame(creator, options)

/**
 * Seat the second player, assign colours, start the game and start the clock.
 */
export const joinGame = (gameId, player) => {
    const game = games.get(gameId)
    if (!game || game.player2 || game.status !== 'waiting') return null

    const white = game.creatorColor === 'black' ? player : game.creator
    const black = game.creatorColor === 'black' ? game.creator : player

    game.player1 = white
    game.player2 = black
    game.white = white
    game.black = black
    game.status = 'playing'
    game.started = true
    game.beganAt = timestamp()
    startTurnClock(game)
    return game
}

export const getGame = (gameId) => games.get(gameId) ?? null

export const removeGame = (gameId) => {
    const game = games.get(gameId)
    if (!game) return null
    clearClockTimer(game)
    games.delete(gameId)
    return game
}

export const getGames = () => [...games.values()]

export const playerIdentityKey = (player) =>
    player && typeof player === 'object' ? (player.identityKey ?? null) : null

export const findActiveGameFor = (identityKey) => {
    if (!identityKey) return null
    for (const game of games.values()) {
        if (game.status === 'ended') continue
        if (
            playerIdentityKey(game.white) === identityKey ||
            playerIdentityKey(game.black) === identityKey
        ) {
            return game
        }
    }
    return null
}

/**
 * Legal moves for the current turn, with mandatory capture and maximum
 * capture already applied.
 */
export const getLegalMoves = (game) => findLegalMoves(game.board, game.turn)

/**
 * Apply a path to the game object. Returns { ok: true, move } or a stable
 * error code. Bad input never throws.
 */
export const playMove = (game, path) => {
    if (game.status === 'ended') return { ok: false, code: 'game_over' }
    if (!validatePath(path)) return { ok: false, code: 'invalid_path' }

    const piece = pieceAt(game.board, path[0])
    if (!piece || piece.color !== game.turn) return { ok: false, code: 'illegal_move' }

    const move = findLegalMoves(game.board, game.turn).find((candidate) =>
        samePath(candidate.path, path),
    )
    if (move) return { ok: true, move: applyMoveToGame(game, move) }

    const captures = findAllCaptureMoves(game.board, game.turn)
    return { ok: false, code: classifyMoveError(game.board, game.turn, path, captures) }
}

/**
 * True once both players have made at least one move and the game is playing.
 */
export const canOfferDraw = (game) => {
    if (game.status !== 'playing') return false
    const colors = new Set(game.history.map((move) => move.color))
    return colors.has('white') && colors.has('black')
}

/**
 * Register the notifier used when a clock expires. The state module never
 * imports the socket server, which keeps state/ and events/ free of cycles.
 */
export const setTimeoutHandler = (handler) => {
    timeoutHandler = typeof handler === 'function' ? handler : null
}

export const resetGames = () => {
    for (const game of games.values()) clearClockTimer(game)
    games.clear()
    gameFactory = null
}
