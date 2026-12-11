import { addUser, getUserCount, removeUser } from '../state/connection.js'
import { fetchCurrentUser } from '../api/auth.js'

export const handleConnectionEvents = (io, socket) => {
    socket.on('join', async (payload = {}, ack) => {
        const token = payload.token || socket.handshake.auth?.token

        if (!token) {
            socket.emit('auth-error', {
                code: 'missing_token',
                message: 'É necessário um token de autenticação válido para entrar.',
            })
            return
        }

        try {
            const user = await fetchCurrentUser(token)

            if (user.blocked) {
                socket.emit('auth-error', {
                    code: 'blocked',
                    message: 'Esta conta está bloqueada.',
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
            const confirmedUser = {
                id: user.id,
                name: user.name,
                nickname: user.nickname,
                rank: user.rank,
            }
            socket.emit('join-confirmed', confirmedUser)
            if (typeof ack === 'function') {
                ack(confirmedUser)
            }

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
