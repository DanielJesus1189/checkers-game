const KING_DIRECTIONS = [
    [1, 1],
    [1, -1],
    [-1, 1],
    [-1, -1],
]

const PROMOTION_SQUARES = {
    white: [29, 30, 31, 32],
    black: [1, 2, 3, 4],
}

/**
 * Create the initial board. Index 0 is square 1 and each cell is either null
 * or { color: 'white' | 'black', king: boolean }. Square 1 is white's
 * bottom-right corner; square 32 is black's top-left corner.
 */
export const createBoard = () => {
    const board = Array.from({ length: 32 }, () => null)
    for (let square = 1; square <= 12; square += 1) {
        board[square - 1] = { color: 'white', king: false }
    }
    for (let square = 21; square <= 32; square += 1) {
        board[square - 1] = { color: 'black', king: false }
    }
    return board
}

export const squareToCoords = (square) => {
    if (!Number.isInteger(square) || square < 1 || square > 32) return null
    const row = Math.floor((square - 1) / 4)
    const index = (square - 1) % 4
    const col = row % 2 === 0 ? 7 - 2 * index : 6 - 2 * index
    return { row, col }
}

export const coordsToSquare = (row, col) => {
    if (!Number.isInteger(row) || !Number.isInteger(col)) return null
    if (row < 0 || row > 7 || col < 0 || col > 7) return null
    if ((row + col) % 2 !== 1) return null
    const index = row % 2 === 0 ? (7 - col) / 2 : (6 - col) / 2
    if (!Number.isInteger(index) || index < 0 || index > 3) return null
    return 4 * row + 1 + index
}

const stepSquare = (square, rowDelta, colDelta) => {
    const coords = squareToCoords(square)
    if (!coords) return null
    return coordsToSquare(coords.row + rowDelta, coords.col + colDelta)
}

export const otherColor = (color) => (color === 'white' ? 'black' : 'white')

export const pieceAt = (board, square) => board[square - 1] ?? null

const isPromotionSquare = (color, square) => PROMOTION_SQUARES[color].includes(square)

const occupied = (board, square, origin) => square !== origin && Boolean(pieceAt(board, square))

const freeForCapture = (board, square, origin) =>
    square !== null && square !== undefined && !occupied(board, square, origin)

const captureOptionsForKing = (board, color, origin, current, captured) => {
    const options = []
    for (const [rowDelta, colDelta] of KING_DIRECTIONS) {
        let step = 1
        for (;;) {
            const square = stepSquare(current, rowDelta * step, colDelta * step)
            if (square === null) break
            if (!occupied(board, square, origin)) {
                step += 1
                continue
            }
            const cell = pieceAt(board, square)
            if (cell.color === color) break
            if (captured.includes(square)) break
            for (let landingStep = step + 1; ; landingStep += 1) {
                const landing = stepSquare(current, rowDelta * landingStep, colDelta * landingStep)
                if (landing === null) break
                if (occupied(board, landing, origin)) break
                options.push({ captured: square, landing })
            }
            break
        }
    }
    return options
}

const captureOptionsForPawn = (board, color, origin, current, captured) => {
    const options = []
    const forward = color === 'white' ? 1 : -1
    for (const side of [-1, 1]) {
        const middle = stepSquare(current, forward, side)
        if (middle === null) continue
        const cell = pieceAt(board, middle)
        if (!cell || cell.color === color || captured.includes(middle)) continue
        const landing = stepSquare(current, forward * 2, side * 2)
        if (landing === null) continue
        if (!freeForCapture(board, landing, origin)) continue
        options.push({ captured: middle, landing })
    }
    return options
}

const exploreCaptures = (board, color, origin, current, path, captured, king) => {
    const options = king
        ? captureOptionsForKing(board, color, origin, current, captured)
        : captureOptionsForPawn(board, color, origin, current, captured)

    if (options.length === 0) {
        return captured.length > 0 ? [{ path: [...path], captured: [...captured] }] : []
    }

    const sequences = []
    for (const option of options) {
        const nextPath = [...path, option.landing]
        const nextCaptured = [...captured, option.captured]
        if (!king && isPromotionSquare(color, option.landing)) {
            sequences.push({ path: nextPath, captured: nextCaptured })
        } else {
            sequences.push(
                ...exploreCaptures(
                    board,
                    color,
                    origin,
                    option.landing,
                    nextPath,
                    nextCaptured,
                    king,
                ),
            )
        }
    }
    return sequences
}

const capturedKings = (board, captured) =>
    captured.filter((square) => pieceAt(board, square)?.king).length

const toMove = (board, color, piece, sequence) => {
    const last = sequence.path[sequence.path.length - 1]
    return {
        path: [...sequence.path],
        captured: [...sequence.captured],
        promotes: !pieceAt(board, piece).king && isPromotionSquare(color, last),
    }
}

const allCaptureSequences = (board, turn) => {
    const sequences = []
    for (let square = 1; square <= 32; square += 1) {
        const cell = pieceAt(board, square)
        if (!cell || cell.color !== turn) continue
        const found = exploreCaptures(board, turn, square, square, [square], [], cell.king)
        for (const sequence of found) sequences.push(toMove(board, turn, square, sequence))
    }
    return sequences
}

const bestCaptures = (board, sequences) => {
    const mostPieces = Math.max(...sequences.map((move) => move.captured.length))
    const byQuantity = sequences.filter((move) => move.captured.length === mostPieces)
    const mostKings = Math.max(...byQuantity.map((move) => capturedKings(board, move.captured)))
    return byQuantity.filter((move) => capturedKings(board, move.captured) === mostKings)
}

const simpleMoves = (board, turn) => {
    const moves = []
    for (let square = 1; square <= 32; square += 1) {
        const cell = pieceAt(board, square)
        if (!cell || cell.color !== turn) continue
        if (cell.king) {
            for (const [rowDelta, colDelta] of KING_DIRECTIONS) {
                for (let step = 1; ; step += 1) {
                    const landing = stepSquare(square, rowDelta * step, colDelta * step)
                    if (landing === null) break
                    if (pieceAt(board, landing)) break
                    moves.push({
                        path: [square, landing],
                        captured: [],
                        promotes: false,
                    })
                }
            }
            continue
        }
        const forward = turn === 'white' ? 1 : -1
        for (const side of [-1, 1]) {
            const landing = stepSquare(square, forward, side)
            if (landing === null || pieceAt(board, landing)) continue
            moves.push({
                path: [square, landing],
                captured: [],
                promotes: isPromotionSquare(turn, landing),
            })
        }
    }
    return moves
}

const sortMoves = (moves) =>
    moves.sort((left, right) => {
        const leftKey = left.path.map((square) => String(square).padStart(2, '0')).join('-')
        const rightKey = right.path.map((square) => String(square).padStart(2, '0')).join('-')
        return leftKey.localeCompare(rightKey)
    })

/**
 * Legal moves for the side to play, already filtered by mandatory capture,
 * then by the greatest number of captured pieces, then captured kings.
 */
export const findLegalMoves = (board, turn) => {
    const captures = allCaptureSequences(board, turn)
    if (captures.length > 0) return sortMoves(bestCaptures(board, captures))
    return sortMoves(simpleMoves(board, turn))
}

/**
 * All capture sequences before the maximum-capture filter. Used only to
 * classify rejected moves.
 */
export const findAllCaptureMoves = (board, turn) => allCaptureSequences(board, turn)

const isSimpleMoveGeometry = (board, turn, path) => {
    if (path.length !== 2) return false
    const [from, to] = path
    const cell = pieceAt(board, from)
    if (!cell || cell.color !== turn) return false
    if (pieceAt(board, to)) return false
    const start = squareToCoords(from)
    const end = squareToCoords(to)
    if (!start || !end) return false
    const rowDelta = end.row - start.row
    const colDelta = end.col - start.col

    if (cell.king) {
        if (Math.abs(rowDelta) !== Math.abs(colDelta) || rowDelta === 0) return false
        const stepRow = Math.sign(rowDelta)
        const stepCol = Math.sign(colDelta)
        for (
            let row = start.row + stepRow, col = start.col + stepCol;
            row !== end.row;
            row += stepRow, col += stepCol
        ) {
            const square = coordsToSquare(row, col)
            if (square !== null && pieceAt(board, square)) return false
        }
        return true
    }

    const forward = cell.color === 'white' ? 1 : -1
    return rowDelta === forward && Math.abs(colDelta) === 1
}

const traceCapturePath = (board, turn, path) => {
    const piece = pieceAt(board, path[0])
    if (!piece || piece.color !== turn) return null

    const captured = []
    for (let i = 1; i < path.length; i += 1) {
        const current = path[i - 1]
        const landing = path[i]
        if (piece.king) {
            const start = squareToCoords(current)
            const end = squareToCoords(landing)
            if (!start || !end) return null
            const rowDelta = end.row - start.row
            const colDelta = end.col - start.col
            if (Math.abs(rowDelta) !== Math.abs(colDelta) || rowDelta === 0) return null
            const stepRow = Math.sign(rowDelta)
            const stepCol = Math.sign(colDelta)
            let enemy = null
            for (let step = 1; ; step += 1) {
                const square = stepSquare(current, stepRow * step, stepCol * step)
                if (square === null) break
                if (square === path[0]) continue
                const cell = pieceAt(board, square)
                if (!cell) {
                    if (square === landing) return null
                    continue
                }
                if (square === landing) return null
                if (cell.color === turn) return null
                if (captured.includes(square)) return null
                enemy = square
                break
            }
            if (enemy === null) return null
            for (let step = 1; ; step += 1) {
                const square = stepSquare(enemy, stepRow * step, stepCol * step)
                if (square === null) return null
                if (square === landing) break
                if (square !== path[0] && pieceAt(board, square)) return null
            }
            if (pieceAt(board, landing) && landing !== path[0]) return null
            captured.push(enemy)
        } else {
            const start = squareToCoords(current)
            const end = squareToCoords(landing)
            if (!start || !end) return null
            const forward = turn === 'white' ? 1 : -1
            if (end.row - start.row !== forward * 2 || Math.abs(end.col - start.col) !== 2) {
                return null
            }
            const middle = coordsToSquare(
                start.row + forward,
                start.col + Math.sign(end.col - start.col),
            )
            if (middle === null) return null
            const cell = pieceAt(board, middle)
            if (!cell || cell.color === turn || captured.includes(middle)) return null
            if (pieceAt(board, landing) && landing !== path[0]) return null
            if (isPromotionSquare(turn, landing) && i !== path.length - 1) return null
            captured.push(middle)
        }
    }
    if (captured.length === 0) return null
    return {
        captured,
        promotes: !piece.king && isPromotionSquare(turn, path[path.length - 1]),
    }
}

/**
 * Classify a rejected move with a stable code.
 */
export const classifyMoveError = (board, turn, path, captures) => {
    if (isSimpleMoveGeometry(board, turn, path)) {
        return captures.length > 0 ? 'capture_mandatory' : 'illegal_move'
    }
    const trace = traceCapturePath(board, turn, path)
    if (!trace || captures.length === 0) return 'illegal_move'

    const mostPieces = Math.max(...captures.map((move) => move.captured.length))
    const byQuantity = captures.filter((move) => move.captured.length === mostPieces)
    const mostKings = Math.max(...byQuantity.map((move) => capturedKings(board, move.captured)))
    const kings = capturedKings(board, trace.captured)
    const stopsEarly = captures.some(
        (move) =>
            path.length < move.path.length &&
            path.every((square, index) => move.path[index] === square),
    )

    if (stopsEarly || trace.captured.length < mostPieces || kings < mostKings) {
        return 'maximum_capture_required'
    }
    return 'illegal_move'
}
