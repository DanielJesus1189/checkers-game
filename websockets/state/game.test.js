import test from 'node:test'
import assert from 'node:assert/strict'

import { coordsToSquare, squareToCoords } from './checkers.js'
import { canOfferDraw, createGame, getLegalMoves, joinGame, playMove } from './game.js'

const emptyBoard = () => Array.from({ length: 32 }, () => null)

const boardFrom = ({ white = {}, black = {} } = {}) => {
    const board = emptyBoard()
    for (const square of white.pawns ?? []) {
        board[square - 1] = { color: 'white', king: false }
    }
    for (const square of white.kings ?? []) {
        board[square - 1] = { color: 'white', king: true }
    }
    for (const square of black.pawns ?? []) {
        board[square - 1] = { color: 'black', king: false }
    }
    for (const square of black.kings ?? []) {
        board[square - 1] = { color: 'black', king: true }
    }
    return board
}

const makeGame = (position = {}) => {
    const game = createGame('white-player', {
        board: boardFrom(position),
        turn: position.turn ?? 'white',
    })
    joinGame(game.id, 'black-player')
    return game
}

const initialGame = () => {
    const game = createGame('white-player')
    joinGame(game.id, 'black-player')
    return game
}

const paths = (moves) => moves.map((move) => move.path.join('>'))

const play = (game, moves) => {
    for (const path of moves) {
        const result = playMove(game, path)
        assert.ok(result.ok, `jogada ${path.join('>')} devia ser legal: ${result.code}`)
    }
    return game
}

test('todas as 32 casas fazem round trip entre número e coordenadas', () => {
    for (let square = 1; square <= 32; square += 1) {
        const coords = squareToCoords(square)
        assert.ok(coords, `casa ${square} sem coordenadas`)
        assert.equal((coords.row + coords.col) % 2, 1, `casa ${square} não é jogável`)
        assert.equal(coordsToSquare(coords.row, coords.col), square)
    }
})

test('as coordenadas de referência estão corretas', () => {
    assert.deepEqual(squareToCoords(1), { row: 0, col: 7 })
    assert.deepEqual(squareToCoords(4), { row: 0, col: 1 })
    assert.deepEqual(squareToCoords(5), { row: 1, col: 6 })
    assert.deepEqual(squareToCoords(8), { row: 1, col: 0 })
    assert.deepEqual(squareToCoords(9), { row: 2, col: 7 })
    assert.deepEqual(squareToCoords(29), { row: 7, col: 6 })
    assert.deepEqual(squareToCoords(32), { row: 7, col: 0 })
})

test('coordenadas fora do tabuleiro ou não jogáveis devolvem null', () => {
    assert.equal(coordsToSquare(0, 6), null)
    assert.equal(coordsToSquare(8, 1), null)
    assert.equal(coordsToSquare(0, 8), null)
    assert.equal(coordsToSquare(-1, 7), null)
})

test('a posição inicial tem peões brancos em 1-12 e negros em 21-32', () => {
    const game = initialGame()
    assert.equal(game.turn, 'white')
    assert.equal(game.status, 'playing')
    assert.equal(game.started, true)
    assert.equal(game.white, 'white-player')
    assert.equal(game.black, 'black-player')
    for (let square = 1; square <= 12; square += 1) {
        assert.deepEqual(game.board[square - 1], { color: 'white', king: false })
    }
    for (let square = 21; square <= 32; square += 1) {
        assert.deepEqual(game.board[square - 1], { color: 'black', king: false })
    }
    assert.equal(game.board[12], null)
    assert.equal(game.board[19], null)
})

test('as brancas têm exatamente 7 jogadas iniciais', () => {
    const game = initialGame()
    assert.deepEqual(paths(getLegalMoves(game)), [
        '9>13',
        '10>13',
        '10>14',
        '11>14',
        '11>15',
        '12>15',
        '12>16',
    ])
})

test('as negras têm 7 respostas a cada jogada inicial das brancas', () => {
    const moves = getLegalMoves(initialGame())
    for (const move of moves) {
        const game = initialGame()
        const result = playMove(game, move.path)
        assert.ok(result.ok)
        assert.equal(getLegalMoves(game).length, 7, `resposta a ${move.path.join('>')}`)
    }
})

test('o peão branco move uma casa na diagonal para a frente', () => {
    const game = makeGame({ white: { pawns: [10] } })
    assert.deepEqual(paths(getLegalMoves(game)), ['10>13', '10>14'])
})

test('o peão branco na borda só tem a diagonal disponível', () => {
    const left = makeGame({ white: { pawns: [9] } })
    assert.deepEqual(getLegalMoves(left).map((move) => move.path), [[9, 13]])

    const right = makeGame({ white: { pawns: [12] } })
    assert.deepEqual(getLegalMoves(right).map((move) => move.path), [
        [12, 15],
        [12, 16],
    ])
})

test('o peão negro move para linhas menores e na borda tem uma só diagonal', () => {
    const center = makeGame({ black: { pawns: [21] }, turn: 'black' })
    assert.deepEqual(getLegalMoves(center).map((move) => move.path), [
        [21, 17],
        [21, 18],
    ])

    const edge = makeGame({ black: { pawns: [24] }, turn: 'black' })
    assert.deepEqual(getLegalMoves(edge).map((move) => move.path), [[24, 20]])
})

test('o peão não move nem captura para trás', () => {
    const game = makeGame({ white: { pawns: [13] }, black: { pawns: [9] } })
    assert.equal(playMove(game, [13, 10]).code, 'illegal_move')
    assert.equal(playMove(game, [13, 9]).code, 'illegal_move')
})

test('as casas ocupadas bloqueiam o peão', () => {
    const game = makeGame({ white: { pawns: [10, 13, 14] } })
    assert.deepEqual(
        getLegalMoves(game).filter((move) => move.path[0] === 10),
        [],
    )
})

test('a dama move qualquer distância nas quatro diagonais', () => {
    const game = makeGame({ white: { kings: [10] } })
    const moves = getLegalMoves(game)
    const movePaths = paths(moves)
    assert.equal(moves.length, 11)
    assert.ok(movePaths.includes('10>17'))
    assert.ok(movePaths.includes('10>32'))
    assert.ok(movePaths.includes('10>3'))
    assert.ok(movePaths.includes('10>1'))
})

test('a dama não salta sobre as suas próprias peças', () => {
    const game = makeGame({ white: { kings: [10], pawns: [6] } })
    const movePaths = paths(getLegalMoves(game).filter((move) => move.path[0] === 10))
    assert.equal(movePaths.length, 9)
    assert.ok(!movePaths.includes('10>3'))
    assert.ok(movePaths.includes('10>1'))
})

test('a dama bloqueada por duas peças inimigas seguidas não tem jogadas', () => {
    const game = makeGame({ white: { kings: [1] }, black: { pawns: [5, 10] } })
    assert.equal(getLegalMoves(game).length, 0)
})

test('a captura é obrigatória: um movimento simples é recusado', () => {
    const game = makeGame({ white: { pawns: [10, 11] }, black: { pawns: [14] } })
    assert.deepEqual(playMove(game, [11, 15]), { ok: false, code: 'capture_mandatory' })
})

test('o peão captura o peão à frente e aterra duas casas depois', () => {
    const game = makeGame({ white: { pawns: [10] }, black: { pawns: [14] } })
    const moves = getLegalMoves(game)
    assert.deepEqual(paths(moves), ['10>19'])
    assert.deepEqual(moves[0].captured, [14])
    assert.equal(moves[0].promotes, false)
})

test('o peão pode capturar uma dama', () => {
    const game = makeGame({ white: { pawns: [10] }, black: { kings: [14] } })
    const moves = getLegalMoves(game)
    assert.deepEqual(paths(moves), ['10>19'])
    assert.deepEqual(moves[0].captured, [14])
})

test('duas peças seguidas não podem ser capturadas', () => {
    const game = makeGame({ white: { kings: [1] }, black: { pawns: [5, 10] } })
    const captures = getLegalMoves(game).filter((move) => move.captured.length > 0)
    assert.deepEqual(captures, [])
})

test('o peão faz uma captura dupla e continua na diagonal', () => {
    const game = makeGame({ white: { pawns: [10] }, black: { pawns: [14, 22] } })
    const moves = getLegalMoves(game)
    assert.deepEqual(paths(moves), ['10>19>26'])
    assert.deepEqual(moves[0].captured, [14, 22])
})

test('a dama captura a longa distância com várias casas de aterragem', () => {
    const game = makeGame({ white: { kings: [1] }, black: { pawns: [14] } })
    const moves = getLegalMoves(game)
    assert.deepEqual(paths(moves), ['1>19', '1>23', '1>28', '1>32'])
    for (const move of moves) assert.deepEqual(move.captured, [14])
})

test('a dama muda de diagonal durante uma captura múltipla', () => {
    const game = makeGame({ white: { kings: [1] }, black: { pawns: [10, 18] } })
    const moves = getLegalMoves(game)
    assert.deepEqual(paths(moves), ['1>14>21', '1>14>25'])
    for (const move of moves) assert.deepEqual(move.captured, [10, 18])
})

test('peças capturadas continuam a bloquear e não são saltadas duas vezes', () => {
    const game = makeGame({ white: { kings: [1] }, black: { pawns: [10, 3] } })
    const moves = getLegalMoves(game)
    assert.ok(moves.length > 0)
    for (const move of moves) {
        assert.equal(move.captured.length, 1)
        assert.ok(!move.captured.includes(3))
    }
})

test('parar uma captura múltipla a meio é recusado', () => {
    const game = makeGame({ white: { pawns: [10] }, black: { pawns: [14, 22] } })
    assert.deepEqual(playMove(game, [10, 19]), {
        ok: false,
        code: 'maximum_capture_required',
    })
})

test('mais peças valem mais do que mais damas', () => {
    const game = makeGame({
        white: { kings: [10] },
        black: { kings: [6], pawns: [14, 28] },
    })
    const moves = getLegalMoves(game)
    assert.deepEqual(paths(moves), ['10>19>32', '10>23>32'])
    for (const move of moves) assert.deepEqual(move.captured, [14, 28])
    assert.ok(!moves.some((move) => move.captured.includes(6)))
})

test('com igual número de peças, decide o número de damas capturadas', () => {
    const game = makeGame({
        white: { kings: [1] },
        black: { pawns: [10, 23], kings: [18] },
    })
    const moves = getLegalMoves(game)
    assert.deepEqual(paths(moves), ['1>14>21', '1>14>25'])
    for (const move of moves) assert.deepEqual(move.captured, [10, 18])
})

test('um empate total deixa várias jogadas legais', () => {
    const game = makeGame({ white: { kings: [1] }, black: { pawns: [14] } })
    assert.equal(getLegalMoves(game).length, 4)
})

test('um peão e uma dama com o mesmo resultado são ambos legais', () => {
    const game = makeGame({
        white: { pawns: [10], kings: [32] },
        black: { pawns: [14, 28] },
    })
    const moves = getLegalMoves(game)
    assert.ok(moves.some((move) => move.path[0] === 10))
    assert.ok(moves.some((move) => move.path[0] === 32))
    for (const move of moves) assert.equal(move.captured.length, 1)
})

test('o peão branco promove ao chegar à última linha', () => {
    const game = makeGame({ white: { pawns: [26] } })
    const result = playMove(game, [26, 30])
    assert.ok(result.ok)
    assert.equal(result.move.promotes, true)
    assert.deepEqual(game.board[29], { color: 'white', king: true })
    assert.equal(game.turn, 'black')
})

test('o peão negro promove ao chegar à primeira linha', () => {
    const game = makeGame({ black: { pawns: [7] }, turn: 'black' })
    const result = playMove(game, [7, 3])
    assert.ok(result.ok)
    assert.equal(result.move.promotes, true)
    assert.deepEqual(game.board[2], { color: 'black', king: true })
})

test('o peão promove numa captura', () => {
    const game = makeGame({ white: { pawns: [22] }, black: { pawns: [26] } })
    const result = playMove(game, [22, 29])
    assert.ok(result.ok)
    assert.deepEqual(result.move.captured, [26])
    assert.equal(result.move.promotes, true)
    assert.deepEqual(game.board[28], { color: 'white', king: true })
})

test('a promoção termina a jogada e não continua a capturar como dama', () => {
    const game = makeGame({ white: { pawns: [22] }, black: { pawns: [26, 25] } })
    const moves = getLegalMoves(game)
    assert.deepEqual(paths(moves), ['22>29'])
    assert.deepEqual(moves[0].captured, [26])
    assert.equal(moves[0].promotes, true)
})

test('a nova dama move como dama na jogada seguinte', () => {
    const game = makeGame({ white: { pawns: [26] }, black: { pawns: [21] } })
    assert.ok(playMove(game, [26, 30]).ok)
    const blackMove = getLegalMoves(game)[0]
    assert.ok(playMove(game, blackMove.path).ok)
    const moves = getLegalMoves(game).filter((move) => move.path[0] === 30)
    assert.ok(moves.length > 1)
    assert.ok(moves.some((move) => move.path.join('>') === '30>16'))
    assert.ok(moves.every((move) => move.promotes === false))
})

test('vencer por captura: o lado sem peças perde', () => {
    const game = makeGame({ white: { pawns: [10] }, black: { pawns: [14] } })
    const result = playMove(game, [10, 19])
    assert.ok(result.ok)
    assert.equal(game.status, 'ended')
    assert.equal(game.complete, true)
    assert.equal(game.winner, 'white')
    assert.equal(game.endReason, 'captured')
    assert.ok(game.endedAt)
})

test('vencer por bloqueio: o lado sem jogadas legais perde', () => {
    const game = makeGame({ white: { pawns: [10] }, black: { pawns: [1] } })
    assert.ok(playMove(game, [10, 13]).ok)
    assert.equal(game.status, 'ended')
    assert.equal(game.winner, 'white')
    assert.equal(game.endReason, 'blocked')
})

test('jogar depois do fim devolve game_over', () => {
    const game = makeGame({ white: { pawns: [10] }, black: { pawns: [14] } })
    assert.ok(playMove(game, [10, 19]).ok)
    assert.deepEqual(playMove(game, [1, 5]), { ok: false, code: 'game_over' })
})

test('códigos de erro de caminho e de peça', () => {
    const game = initialGame()
    assert.equal(playMove(game, [10]).code, 'invalid_path')
    assert.equal(playMove(game, [10, 99]).code, 'invalid_path')
    assert.equal(playMove(game, [21, 17]).code, 'illegal_move')
    assert.equal(playMove(game, [13, 9]).code, 'illegal_move')
    assert.equal(playMove(game, [9, 5]).code, 'illegal_move')
})

test('playMove devolve a jogada e actualiza o histórico', () => {
    const game = initialGame()
    const move = getLegalMoves(game)[0]
    const result = playMove(game, move.path)
    assert.ok(result.ok)
    assert.deepEqual(result.move.path, move.path)
    assert.equal(result.move.color, 'white')
    assert.deepEqual(game.history[0].path, move.path)
    assert.equal(game.moves, 1)
    assert.equal(game.turn, 'black')
})

test('repetição tripla: só empata na terceira ocorrência', () => {
    const game = makeGame({ white: { kings: [2] }, black: { kings: [32] } })
    const cycle = [
        [2, 6],
        [32, 28],
        [6, 2],
        [28, 32],
    ]

    play(game, cycle)
    assert.equal(game.status, 'playing')

    play(game, cycle.slice(0, 3))
    assert.equal(game.status, 'playing')

    play(game, [cycle[3]])
    assert.equal(game.status, 'ended')
    assert.equal(game.winner, null)
    assert.equal(game.endReason, 'draw_repetition')
})

test('a regra das 20 jogadas dispara aos 40 meios-movimentos sem peão nem captura', () => {
    const game = makeGame({ white: { kings: [1] }, black: { kings: [32] } })
    game.quietPlies = 39
    assert.ok(playMove(game, [1, 5]).ok)
    assert.equal(game.quietPlies, 40)
    assert.equal(game.status, 'ended')
    assert.equal(game.winner, null)
    assert.equal(game.endReason, 'draw_20_moves')
})

test('um movimento de peão reinicia o contador das 20 jogadas', () => {
    const game = makeGame({ white: { pawns: [10] }, black: { kings: [32] } })
    game.quietPlies = 39
    assert.ok(playMove(game, [10, 13]).ok)
    assert.equal(game.quietPlies, 0)
    assert.equal(game.status, 'playing')
})

test('uma captura reinicia o contador das 20 jogadas', () => {
    const game = makeGame({ white: { pawns: [10] }, black: { pawns: [14, 32] } })
    game.quietPlies = 39
    assert.ok(playMove(game, [10, 19]).ok)
    assert.equal(game.quietPlies, 0)
    assert.equal(game.status, 'playing')
})

test('a regra das 12 jogadas declara empate no 12.º movimento do lado forte', () => {
    const game = makeGame({ white: { kings: [1, 2, 3] }, black: { kings: [32] } })
    assert.deepEqual(game.twelveMove, { color: 'white', moves: 0 })
    game.twelveMove = { color: 'white', moves: 11 }
    assert.ok(playMove(game, [1, 5]).ok)
    assert.deepEqual(game.twelveMove, { color: 'white', moves: 12 })
    assert.equal(game.status, 'ended')
    assert.equal(game.winner, null)
    assert.equal(game.endReason, 'draw_12_move_rule')
})

test('capturar a última dama no 12.º movimento dá vitória, não empate', () => {
    const game = makeGame({ white: { kings: [30, 31, 32] }, black: { kings: [28] } })
    game.twelveMove = { color: 'white', moves: 11 }
    const result = playMove(game, [32, 23])
    assert.ok(result.ok)
    assert.deepEqual(result.move.captured, [28])
    assert.equal(game.status, 'ended')
    assert.equal(game.winner, 'white')
    assert.equal(game.endReason, 'captured')
})

test('a regra das 12 jogadas conta apenas os movimentos do lado forte', () => {
    const game = makeGame({ white: { kings: [29, 30, 31] }, black: { kings: [1] } })
    assert.ok(playMove(game, [30, 27]).ok)
    assert.deepEqual(game.twelveMove, { color: 'white', moves: 1 })

    const blackMove = getLegalMoves(game)[0]
    assert.ok(playMove(game, blackMove.path).ok)
    assert.deepEqual(game.twelveMove, { color: 'white', moves: 1 })

    assert.ok(playMove(game, [29, 25]).ok)
    assert.deepEqual(game.twelveMove, { color: 'white', moves: 2 })
})

test('canOfferDraw só é verdadeiro depois de cada jogador ter jogado', () => {
    const game = initialGame()
    assert.equal(canOfferDraw(game), false)

    assert.ok(playMove(game, getLegalMoves(game)[0].path).ok)
    assert.equal(canOfferDraw(game), false)

    assert.ok(playMove(game, getLegalMoves(game)[0].path).ok)
    assert.equal(canOfferDraw(game), true)
})

test('um playout determinista termina sempre com um fim válido', () => {
    const reasons = new Set([
        'captured',
        'blocked',
        'draw_repetition',
        'draw_20_moves',
        'draw_12_move_rule',
    ])

    let seed = 1
    const random = () => {
        seed = (seed * 1664525 + 1013904223) >>> 0
        return seed / 0x100000000
    }

    const game = initialGame()
    let plies = 0
    while (game.status !== 'ended') {
        const moves = getLegalMoves(game)
        assert.ok(moves.length > 0, 'sem jogadas antes do fim')
        const move = random() < 0.5 ? moves[0] : moves[moves.length - 1]
        const result = playMove(game, move.path)
        assert.ok(result.ok, result.code)
        plies += 1
        assert.ok(plies < 1000, 'o playout não terminou')
    }

    assert.equal(game.complete, true)
    assert.ok(reasons.has(game.endReason), `razão inesperada: ${game.endReason}`)
})
