import { Server } from 'socket.io'

import { config, configure } from './services/config.js'
import { stopSettingsRefresh } from './services/settings.js'
import { setTimeoutHandler } from './state/game.js'
import { handleConnectionEvents } from './events/connection.js'
import {
    handleGameEvents,
    handleGameTimeout,
    shutdownGameState,
} from './events/game.js'
import { handleRankedEvents, shutdownRankedState, startRanked } from './events/ranked.js'
import { handleTournamentEvents, startTournaments, stopTournaments } from './events/tournament.js'

export const server = {
    io: null,
}

/**
 * Apply the subset of runtime options the tests and the entrypoint may override.
 * Undefined values keep the environment configuration.
 */
const applyOptions = (options) => {
    configure({
        corsOrigins: options.corsOrigin ?? options.corsOrigins,
        gameClockSeconds: options.gameClockSeconds,
        reconnectGraceSeconds: options.reconnectGraceSeconds,
        drawPolicy: options.drawPolicy,
        drawOfferCooldownMs: options.drawOfferCooldownMs,
        resultRetentionMs: options.resultRetentionMs,
        persistenceAttempts: options.persistenceAttempts,
        persistenceRetryDelayMs: options.persistenceRetryDelayMs,
        requestTimeoutMs: options.requestTimeoutMs,
        rankedEnabled: options.rankedEnabled,
        matchRankWindow: options.matchRankWindow,
        matchWindowStep: options.matchWindowStep,
        matchWindowStepSeconds: options.matchWindowStepSeconds,
        queueTimeoutSeconds: options.queueTimeoutSeconds,
        queueDisconnectGraceSeconds: options.queueDisconnectGraceSeconds,
        matchTickMs: options.matchTickMs,
        queueUpdateMs: options.queueUpdateMs,
        stateDir: options.stateDir,
        apiRetryMaxBackoffSeconds: options.apiRetryMaxBackoffSeconds,
        rankedStartAttempts: options.rankedStartAttempts,
    })
}

export const serverStart = (port, options = {}) => {
    applyOptions(options)

    const io = new Server(port, {
        cors: {
            origin: config.corsOrigins,
            methods: ['GET', 'POST'],
        },
        maxHttpBufferSize: 10_000,
    })

    server.io = io
    setTimeoutHandler((game) => handleGameTimeout(io, game))

    io.on('connection', (socket) => {
        console.log('[Connection] New socket:', socket.id)

        handleConnectionEvents(io, socket)
        handleGameEvents(io, socket)
        handleRankedEvents(io, socket)
        handleTournamentEvents(io, socket)
    })

    void startRanked(io)
    void startTournaments(io).catch((error) => {
        console.error(`[Tournaments] Coordinator failed to start: ${error.message}`)
    })

    return io
}

/**
 * Close the server and release every timer created by the game layer.
 */
export const serverStop = async () => {
    stopSettingsRefresh()
    setTimeoutHandler(null)
    stopTournaments()
    await shutdownRankedState()
    shutdownGameState()

    const io = server.io
    server.io = null
    if (!io) return

    await new Promise((resolve) => io.close(resolve))
}
