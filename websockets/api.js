const API_URL = process.env.API_URL || 'http://localhost:8000'

/**
 * Validate a Sanctum token against the REST API and return the server-side
 * user profile. The client is never trusted for identity data.
 */
export const fetchCurrentUser = async (token) => {
    const response = await fetch(`${API_URL}/api/users/me`, {
        headers: {
            Accept: 'application/json',
            Authorization: `Bearer ${token}`,
        },
    })

    if (!response.ok) {
        const error = new Error(response.status === 403 ? 'User is blocked' : 'Invalid token')
        error.status = response.status
        throw error
    }

    const body = await response.json()
    return body.data ?? body
}
