import assert from 'node:assert/strict'
import { after, test } from 'node:test'
import { io as createClient } from 'socket.io-client'

import { serverStart } from '../server.js'

const io = serverStart(0, { corsOrigin: 'http://localhost:5173' })
const address = io.httpServer.address()
const port = address.port
const url = `http://localhost:${port}`

after(async () => {
  await new Promise((resolve) => io.close(resolve))
})

test('a client can connect and an invalid token is rejected on join', async () => {
  const client = createClient(url, { transports: ['websocket'], forceNew: true })

  try {
    await new Promise((resolve, reject) => {
      const timeout = setTimeout(() => reject(new Error('connect timeout')), 3000)
      client.on('connect_error', reject)
      client.on('connect', () => {
        clearTimeout(timeout)
        resolve()
      })
    })

    const authError = await new Promise((resolve) => {
      client.once('auth-error', resolve)
      client.emit('join', { token: 'invalid-token' })
    })

    assert.equal(authError.code, 'invalid_token')
  } finally {
    client.close()
  }
})
