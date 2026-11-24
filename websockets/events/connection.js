import { addUser, getUserCount, removeUser } from '../state/connection.js'
import { fetchCurrentUser } from '../api.js'

export const handleConnectionEvents = (io, socket) => {
    socket.on('join', async (payload = {}) => {
        const token = payload.token || socket.handshake.auth?.token

        if (!token) {
            socket.emit('auth-error', {
                code: 'missing_token',
                message: 'A valid authentication token is required to join.',
            })
            return
        }

        try {
            const user = await fetchCurrentUser(token)

            if (user.blocked) {
                socket.emit('auth-error', {
                    code: 'blocked',
                    message: 'This account is blocked.',
                })
                return
            }

            addUser(socket.id, {
                id: user.id,
                name: user.name,
                nickname: user.nickname,
                role: user.role,
                rank: user.rank,
            })
            socket.emit('join-confirmed', {
                id: user.id,
                name: user.name,
                nickname: user.nickname,
                rank: user.rank,
            })

            console.log(`[Connection] User ${user.name} has joined the server`)
            console.log(`[Connection] ${getUserCount()} users online`)
        } catch (error) {
            socket.emit('auth-error', {
                code: error.status === 403 ? 'blocked' : 'invalid_token',
                message: error.message,
            })
        }
    })

    socket.on('leave', () => {
        const user = removeUser(socket.id)

        if (user) {
            console.log(`[Connection] User ${user.name} has left the server`)
        }

        console.log(`[Connection] ${getUserCount()} users online`)
    })

    socket.on('disconnect', () => {
        removeUser(socket.id)
        console.log(`[Connection] Connection lost: ${socket.id}`)
        console.log(`[Connection] ${getUserCount()} users online`)
    })
}
