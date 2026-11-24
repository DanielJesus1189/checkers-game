import assert from 'node:assert/strict'
import { test } from 'node:test'

import { ENGINE_VERSION } from '../src/index.js'

test('the engine package is wired and exposes its version', () => {
  assert.equal(typeof ENGINE_VERSION, 'string')
  assert.match(ENGINE_VERSION, /^\d+\.\d+\.\d+$/)
})
