import { config } from './config.js'
import {
    canOfferDraw,
    getGames,
    getLegalMoves,
    remainingClocks,
} from '../state/game.js'
import { getSpectatorCount } from '../state/spectators.js'
import { isIdentityConnected } from '../state/connection.js'

const publicPlayer = (player) => {
    if (!player) return null
    const isBot = Boolean(player.isBot)
    return {
        nickname: player.nickname ?? 'Convidado',
        rank: player.rank ?? null,
        isGuest: Boolean(player.isGuest),
        isBot,
        botLevel: isBot ? (player.botLevel ?? 1) : null,
        connected: isBot ? true : (player.identityKey ? isIdentityConnected(player.identityKey) : true),
    }
}

const cloneBoard = (board) =>
    board.map((cell) => (cell ? { color: cell.color, king: cell.king } : null))

export const drawPolicyAllows = (game) => {
    if (config.drawPolicy === 'free') return true

    const pieces = game.board.filter(Boolean)
    if (pieces.length > 8) return false

    const hasWhiteKing = pieces.some((piece) => piece.color === 'white' && piece.king)
    const hasBlackKing = pieces.some((piece) => piece.color === 'black' && piece.king)
    return hasWhiteKing && hasBlackKing
}

const canViewerOfferDraw = (game, viewerColor) => {
    if (!viewerColor || game.status !== 'playing') return false
    if (game.drawOffer) return false
    if (!canOfferDraw(game) || !drawPolicyAllows(game)) return false
    const lastOffer = game.drawCooldowns?.[viewerColor] ?? 0
    return Date.now() - lastOffer >= config.drawOfferCooldownMs
}

/**
 * Full public snapshot.
 * - Players receive viewer "player" and legalMoves only on their own turn.
 * - Spectators receive viewer "spectator", no legalMoves and no personal
 *   settlement data (no balances/rank deltas).
 */
export const buildSnapshot = (game, viewerColor = null, { spectator = false } = {}) => {
    const clocks = remainingClocks(game)
    const last = game.history[game.history.length - 1] ?? null
    const role = spectator ? 'spectator' : 'player'

    const rankOnly = (player) =>
        player
            ? {
                  rankBefore: player.rankBefore ?? null,
                  rankAfter: player.rankAfter ?? null,
                  delta: player.delta ?? 0,
                  prize: player.prize ?? 0,
                  refund: player.refund ?? 0,
              }
            : null

    const settlementInfo =
        !spectator && game.settlementData
            ? {
                  players: {
                      white: rankOnly(game.settlementData.players?.white),
                      black: rankOnly(game.settlementData.players?.black),
                  },
                  prize: game.settlementData.prize ?? 0,
                  winnerId: game.settlementData.winnerId ?? null,
                  winnerNickname: game.settlementData.winnerNickname ?? null,
                  you: viewerColor ? (game.settlementData.players?.[viewerColor] ?? null) : null,
              }
            : null

    const snapshot = {
        id: game.id,
        type: game.type ?? 'casual',
        entryFee: game.entryFee ?? 0,
        prize: game.prize ?? 0,
        settlement: game.settlement ?? 'none',
        settlementInfo,
        tournament: game.tournament ?? null,
        status: game.status,
        players: {
            white: publicPlayer(game.white),
            black: publicPlayer(game.black),
        },
        board: cloneBoard(game.board),
        turn: game.turn,
        clocks: { ...clocks, serverNow: Date.now() },
        moveNumber: game.moves,
        lastMove: last ? { path: [...last.path], captured: [...last.captured] } : null,
        moves: game.history.map((move) => [...move.path]),
        history: game.history.map((move) => ({
            color: move.color,
            path: [...move.path],
            captured: [...move.captured],
            promotes: Boolean(move.promotes),
        })),
        draw: {
            offeredBy: game.drawOffer?.color ?? null,
            canOffer: spectator ? false : canViewerOfferDraw(game, viewerColor),
        },
        result:
            game.status === 'ended'
                ? { winner: game.winner ?? null, reason: game.endReason ?? null }
                : null,
        you: { color: spectator ? null : (viewerColor ?? null), role },
        spectators: getSpectatorCount(game.id),
    }

    if (!spectator && viewerColor && game.status === 'playing' && game.turn === viewerColor) {
        snapshot.legalMoves = getLegalMoves(game).map((move) => [...move.path])
    }

    return snapshot
}

const publicCreator = (player) => ({
    nickname: player?.nickname ?? 'Convidado',
    rank: player?.rank ?? null,
    isGuest: Boolean(player?.isGuest),
})

/**
 * Waiting games visible in the lobby, personalised with the caller's own flag.
 * Private casual games are excluded (they are not listed/watchable).
 */
export const buildLobbyGames = (identityKey) =>
    getGames()
        .filter((game) => game.status === 'waiting' && game.type !== 'ranked' && game.isPublic !== false)
        .map((game) => ({
            id: game.id,
            creator: publicCreator(game.creator),
            color: game.creatorColor,
            clockSeconds: Math.round((game.clock?.initialMs ?? 0) / 1000),
            createdAt: game.createdAt,
            own:
                Boolean(identityKey) &&
                (game.creator?.identityKey === identityKey ||
                    game.white?.identityKey === identityKey ||
                    game.black?.identityKey === identityKey),
        }))

const liveGameEntry = (game) => ({
    id: game.id,
    type: game.type ?? 'casual',
    players: {
        white: publicPlayer(game.white),
        black: publicPlayer(game.black),
    },
    moveNumber: game.moves,
    spectators: getSpectatorCount(game.id),
    startedAt: game.beganAt ?? game.createdAt ?? null,
    clockSeconds: Math.round((game.clock?.initialMs ?? 0) / 1000),
    entryFee: game.entryFee ?? 0,
    prize: game.prize ?? 0,
    tournament: game.tournament ? { id: game.tournament.id, name: game.tournament.name, round: game.tournament.round, roundLabel: game.tournament.roundLabel } : null,
})

/**
 * Public in-progress games for the live list.
 * Ranked is always public; casual only when marked public.
 */
export const buildLiveGames = () =>
    getGames()
        .filter((game) => game.status === 'playing' && game.isPublic !== false)
        .map((game) => liveGameEntry(game))
        .sort((a, b) => {
            if (b.spectators !== a.spectators) return b.spectators - a.spectators
            return String(b.startedAt ?? '').localeCompare(String(a.startedAt ?? ''))
        })
