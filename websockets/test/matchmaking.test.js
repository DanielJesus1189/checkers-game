import assert from 'node:assert/strict'
import test from 'node:test'

import { currentWindow, findMatch } from '../services/matchmaking.js'

const config = {
    matchRankWindow: 200,
    matchWindowStep: 50,
    matchWindowStepSeconds: 10,
}

test('currentWindow widens over time', () => {
    const now = 100_000
    assert.equal(currentWindow(now, now, config), 200)
    assert.equal(currentWindow(now - 9_999, now, config), 200)
    assert.equal(currentWindow(now - 10_000, now, config), 250)
    assert.equal(currentWindow(now - 30_000, now, config), 350)
})

test('findMatch returns null when no pair is compatible', () => {
    const now = 100_000
    const queue = [
        { identityKey: 'u:1', rank: 100, joinedAt: now },
        { identityKey: 'u:2', rank: 500, joinedAt: now },
    ]
    assert.equal(findMatch(queue, now, config), null)
})

test('findMatch picks closest compatible pair and respects widened window', () => {
    const now = 100_000
    const queue = [
        { identityKey: 'u:1', rank: 1000, joinedAt: now - 30_000 }, // window 350
        { identityKey: 'u:2', rank: 1400, joinedAt: now - 30_000 },
        { identityKey: 'u:3', rank: 1300, joinedAt: now - 30_000 },
    ]
    const match = findMatch(queue, now, config)
    assert.deepEqual(new Set(match), new Set(['u:2', 'u:3']))
})

test('findMatch prefers longer waiter when diffs tie', () => {
    const now = 100_000
    const queue = [
        { identityKey: 'u:1', rank: 1000, joinedAt: now - 20_000 },
        { identityKey: 'u:2', rank: 1100, joinedAt: now - 5_000 },
        { identityKey: 'u:3', rank: 900, joinedAt: now - 1_000 },
    ]
    // u1-u2 diff 100, u1-u3 diff 100; u1 waited longest among tied max wait
    const match = findMatch(queue, now, config)
    assert.deepEqual(new Set(match), new Set(['u:1', 'u:2']))
})
