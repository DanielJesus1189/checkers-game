import { config } from './config.js'

const serviceHeaders = () => ({
  Accept: 'application/json',
  'Content-Type': 'application/json',
  ...(config.serviceToken ? { 'X-Service-Token': config.serviceToken } : {}),
})

const json = async (response) => {
  const text = await response.text()
  if (!text) return null
  try { return JSON.parse(text) } catch { return null }
}

const request = async (path, options = {}) => {
  const baseUrl = String(config.apiUrl || '').replace(/\/+$/, '')
  const normalizedPath = path.startsWith('/api/')
    ? path.slice(4)
    : path
  const url = `${baseUrl}${normalizedPath}`
  const response = await fetch(url, {
    ...options,
    headers: { ...serviceHeaders(), ...(options.headers ?? {}) },
  })
  const data = await json(response)
  return { ok: response.ok, status: response.status, data }
}

export const listInProgressTournaments = async () => {
  const res = await request('/tournaments?status=in_progress&per_page=50')
  if (!res.ok) throw new Error(`tournaments_list_${res.status}`)
  return res.data?.data ?? []
}

export const getTournamentDetail = async (tournamentId) => {
  const res = await request(`/tournaments/${tournamentId}`)
  if (!res.ok) throw new Error(`tournament_detail_${res.status}`)
  return res.data?.data ?? res.data
}

export const getNextMatches = async (tournamentId) => {
  const res = await request(`/internal/tournaments/${tournamentId}/next-matches`, { method: 'GET' })
  if (!res.ok) throw new Error(`next_matches_${res.status}`)
  const data = res.data?.data ?? []
  // The enriched contract returns { tournament, players, matches }; older API
  // versions returned a bare array. Both are accepted so the WS keeps working.
  if (Array.isArray(data)) return data
  return Array.isArray(data?.matches) ? data.matches : []
}

export const getTournamentEvents = async (afterId = 0) => {
  const res = await request(`/internal/tournament-events?after_id=${Number(afterId) || 0}`, { method: 'GET' })
  if (!res.ok) throw new Error(`tournament_events_${res.status}`)
  const events = res.data?.data ?? []
  return Array.isArray(events) ? events : []
}

export const attachTournamentGame = async (tournamentId, matchId, payload) => {
  return request(`/internal/tournaments/${tournamentId}/matches/${matchId}/game`, {
    method: 'POST',
    body: JSON.stringify(payload),
  })
}

export const reportWalkover = async (tournamentId, matchId, winnerId) => {
  return request(`/internal/tournaments/${tournamentId}/matches/${matchId}/walkover`, {
    method: 'POST',
    body: JSON.stringify({ winner_id: winnerId }),
  })
}

export const getPublicGame = async (uuid) => {
  const res = await request(`/games/${uuid}`)
  if (!res.ok) return null
  return res.data?.data ?? res.data
}
