import { config } from './services/config.js'
import { startSettingsRefresh } from './services/settings.js'
import { serverStart, serverStop } from './server.js'

serverStart(config.port, { corsOrigin: config.corsOrigins })
startSettingsRefresh()

console.log(`Socket.io server running on port ${config.port}`)
console.log(`CORS origins: ${config.corsOrigins.join(', ')}`)
if (!config.serviceToken) {
    console.warn(
        '[Config] SERVICE_TOKEN is empty: the API will reject every internal request and registered users cannot sign in.',
    )
}
console.log('Waiting for connections...')

const shutdown = async (signal) => {
    console.log(`[Server] ${signal} received, shutting down`)
    await serverStop()
    process.exit(0)
}

process.on('SIGINT', () => shutdown('SIGINT'))
process.on('SIGTERM', () => shutdown('SIGTERM'))
