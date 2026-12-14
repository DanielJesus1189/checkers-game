import {
  endReasonLabels,
  tournamentSchemeLabel as schemeLabel,
  transactionStatusLabels,
  transactionTypeLabels,
} from './labels'

const LOCALE = 'pt-PT'

export const formatInteger = (value) =>
  new Intl.NumberFormat(LOCALE, { maximumFractionDigits: 0 }).format(Number(value) || 0)

export const formatEuro = (value) =>
  new Intl.NumberFormat(LOCALE, {
    style: 'currency',
    currency: 'EUR',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(Number(value) || 0)

export const formatTransactionType = (type) => transactionTypeLabels[type] ?? type ?? '—'

export const formatTransactionStatus = (status) => transactionStatusLabels[status] ?? status ?? '—'

export const formatDate = (value) => {
  if (!value) return '—'
  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? '—' : new Intl.DateTimeFormat(LOCALE).format(date)
}

export const formatDateTime = (value) => {
  if (!value) return '—'
  const date = new Date(value)
  return Number.isNaN(date.getTime())
    ? '—'
    : new Intl.DateTimeFormat(LOCALE, {
        dateStyle: 'short',
        timeStyle: 'short',
        hourCycle: 'h23',
      }).format(date)
}

export const formatDuration = (seconds) => {
  if (seconds === null || seconds === undefined || !Number.isFinite(Number(seconds))) {
    return '—'
  }
  const totalSeconds = Math.max(0, Math.floor(Number(seconds)))
  const minutes = Math.floor(totalSeconds / 60)
  const remainder = totalSeconds % 60
  return `${minutes}:${String(remainder).padStart(2, '0')}`
}

export const formatEndReason = (reason) => endReasonLabels[reason] ?? reason ?? '—'

export const formatClock = (milliseconds) => {
  const total = Number(milliseconds)
  if (!Number.isFinite(total)) return '—'
  const seconds = Math.max(0, Math.ceil(total / 1000))
  const minutes = Math.floor(seconds / 60)
  const remainder = seconds % 60
  return `${String(minutes).padStart(2, '0')}:${String(remainder).padStart(2, '0')}`
}

export const formatSnapshotMove = (move) => {
  const path = Array.isArray(move?.path) ? move.path : []
  if (path.length < 2) return '—'
  const captured = Array.isArray(move?.captured) ? move.captured.length : 0
  const separator = captured > 0 ? 'x' : '-'
  return `${path[0]}${separator}${path[path.length - 1]}`
}

export const formatMove = (move) => {
  if (!move || typeof move !== 'object') return String(move ?? '—')

  const from = move.from ?? move.from_square ?? '—'
  const to = move.to ?? move.to_square ?? '—'
  const captures = move.capture ?? move.is_capture ?? move.captured ?? move.captured_square
  return `${from}${captures ? 'x' : '-'}${to}`
}

export const tournamentStageLabel = (maxPlayers, round) => {
  const stagesBySize = {
    4: ['Meias-finais', 'Final'],
    8: ['Quartos de final', 'Meias-finais', 'Final'],
    16: ['Oitavos de final', 'Quartos de final', 'Meias-finais', 'Final'],
  }
  return stagesBySize[Number(maxPlayers)]?.[Number(round) - 1] ?? `Ronda ${round}`
}

export const tournamentSchemeLabel = (key) => schemeLabel(key)

export const tournamentPrizeForRound = (maxPlayers, round) => {
  const rounds = Number(maxPlayers) === 4 ? 2 : Number(maxPlayers) === 8 ? 3 : 4
  if (Number(round) === rounds) return 'champion'
  if (Number(maxPlayers) === 4) return 'semifinal'
  if (Number(maxPlayers) === 8) return Number(round) === 1 ? 'quarterfinal' : 'semifinal'
  if (Number(round) === 1) return 'round1'
  if (Number(round) === 2) return 'quarterfinal'
  return 'semifinal'
}

export const tournamentPrizeWon = (tournament, userId) => {
  const maxPlayers = Number(tournament?.max_players)
  const pool = Number(tournament?.pool)
  if (!Number.isFinite(maxPlayers) || !Number.isFinite(pool) || userId === null || userId === undefined) {
    return null
  }

  const rounds = Math.ceil(Math.log2(maxPlayers))
  const matches = (tournament.bracket ?? []).flatMap((round) =>
    (round.matches ?? []).map((match) => ({ ...match, round: Number(round.round) })),
  )
  const finishedMatches = matches.filter(
    (match) => match.status === 'finished' && match.winner_id !== null && match.winner_id !== undefined,
  )
  const amountForRound = (round) => {
    if (round === rounds) {
      const alreadyAwarded = finishedMatches
        .filter((match) => match.round < rounds)
        .reduce((total, match) => {
          const key = tournamentPrizeForRound(maxPlayers, match.round)
          const percentage = Number(tournament.prize_scheme?.[key]) || 0
          return total + Math.floor((pool * percentage) / 100)
        }, 0)
      return Math.max(0, pool - alreadyAwarded)
    }

    const key = tournamentPrizeForRound(maxPlayers, round)
    const percentage = Number(tournament.prize_scheme?.[key]) || 0
    return Math.floor((pool * percentage) / 100)
  }

  return finishedMatches
    .filter((match) => String(match.winner_id) === String(userId))
    .reduce((total, match) => total + amountForRound(match.round), 0)
}
