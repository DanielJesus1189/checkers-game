import { config } from './config.js'

const parseBody = (text) => {
    if (!text) return null
    try {
        return JSON.parse(text)
    } catch {
        return null
    }
}

const request = async (path, { method = 'GET', token = null, body = null, timeoutMs } = {}) => {
    const headers = {
        Accept: 'application/json',
        'X-Service-Token': config.serviceToken,
    }
    if (token) headers.Authorization = `Bearer ${token}`
    if (body !== null) headers['Content-Type'] = 'application/json'

    const response = await fetch(`${config.apiUrl}${path}`, {
        method,
        headers,
        body: body === null ? undefined : JSON.stringify(body),
        signal: AbortSignal.timeout(timeoutMs ?? config.requestTimeoutMs),
    })

    const data = parseBody(await response.text())

    if (!response.ok) {
        const error = new Error(
            data?.message || `API request failed with status ${response.status}`,
        )
        error.status = response.status
        error.data = data
        throw error
    }

    return data
}

/**
 * Validate a Sanctum token against the internal API. Never trusts identity
 * data sent by the client.
 */
export const verifyToken = async (token) => {
    const body = await request('/internal/auth/verify', { token })
    return body?.data ?? body
}

export const fetchPublicSettings = async () => {
    const body = await request('/settings/public')
    return body?.data ?? body
}

export const createGameRecord = (payload) =>
    request('/internal/games', { method: 'POST', body: payload })

export const finishGameRecord = (uuid, payload) =>
    request(`/internal/games/${uuid}/finish`, { method: 'POST', body: payload })

export const cancelGameRecord = (uuid) =>
    request(`/internal/games/${uuid}/cancel`, { method: 'POST' })
