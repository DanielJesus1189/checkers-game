import { Server } from 'socket.io'
import { ENGINE_VERSION } from '@checkers/engine'
import { handleConnectionEvents } from './events/connection.js'
import { handleGameEvents } from './events/game.js'

export const server = {
    io: null,
}

const parseOrigins = (value) =>
    String(value)
        .split(',')
        .map((origin) => origin.trim())
        .filter(Boolean)

export const serverStart = (port, { corsOrigin = 'http://localhost:5173' } = {}) => {
    server.io = new Server(port, {
        cors: {
            origin: parseOrigins(corsOrigin),
            methods: ['GET', 'POST'],
        },
    })

    server.io.on('connection', (socket) => {
        console.log('[Connection] New socket:', socket.id)

        handleConnectionEvents(server.io, socket)
        handleGameEvents(server.io, socket)
    })

    console.log(`[Server] Checkers engine version: ${ENGINE_VERSION}`)

    return server.io
}
