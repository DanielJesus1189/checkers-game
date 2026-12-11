const notImplemented = (socket, event) => {
    socket.emit('game-error', {
        code: 'not_implemented',
        message: `${event} estará disponível na Fase 10.`,
    })
}

/**
 * Game handlers are intentionally thin stubs until Phase 10. The memory-game
 * logic from Lab 05 is not ported.
 */
export const handleGameEvents = (io, socket) => {
    socket.on('get-games', () => {
        socket.emit('games', [])
    })

    socket.on('create-game', () => notImplemented(socket, 'create-game'))
    socket.on('join-game', () => notImplemented(socket, 'join-game'))
    socket.on('leave-game', () => notImplemented(socket, 'leave-game'))
    socket.on('move', () => notImplemented(socket, 'move'))
    socket.on('resign', () => notImplemented(socket, 'resign'))
    socket.on('offer-draw', () => notImplemented(socket, 'offer-draw'))
    socket.on('accept-draw', () => notImplemented(socket, 'accept-draw'))
    socket.on('decline-draw', () => notImplemented(socket, 'decline-draw'))
    socket.on('spectate-game', () => notImplemented(socket, 'spectate-game'))
    socket.on('rejoin-game', () => notImplemented(socket, 'rejoin-game'))
}
