import axios from 'axios'

axios.defaults.baseURL = process.env.API_BASE_URL || 'http://localhost:8000/api'

/**
 * Validate a Sanctum token against the REST API and return the server-side
 * user profile. The client is never trusted for identity data.
 */
export const fetchCurrentUser = async (token) => {
  try {
    const response = await axios.get('/users/me', {
      headers: {
        Accept: 'application/json',
        Authorization: `Bearer ${token}`,
      },
    })

    const body = response.data
    return body.data ?? body
  } catch (error) {
    const status = error.response?.status
    if (status === 401) {
      const invalidToken = new Error('Token inválido')
      invalidToken.status = 401
      throw invalidToken
    }
    if (status === 403) {
      const blocked = new Error('Utilizador bloqueado')
      blocked.status = 403
      throw blocked
    }
    throw error
  }
}
