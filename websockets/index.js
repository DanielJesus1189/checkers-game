import 'dotenv/config'

import { serverStart } from './server.js'

const PORT = process.env.PORT || 3001
const CORS_ORIGIN = process.env.CORS_ORIGIN || 'http://localhost:5173'

serverStart(PORT, { corsOrigin: CORS_ORIGIN })

console.log(`Socket.io server running on port ${PORT}`)
console.log(`CORS origin: ${CORS_ORIGIN}`)
console.log('Waiting for connections...')