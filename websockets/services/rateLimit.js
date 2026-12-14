import { performance } from 'node:perf_hooks'

const buckets = new Map()

/**
 * In-memory token bucket per socket and action. Cheap protection against event
 * flooding; the server never trusts the client for the identity.
 */
export const consume = (socketId, action, { capacity = 10, refillIntervalMs = 1000 } = {}) => {
    const key = `${socketId}:${action}`
    const now = performance.now()
    const bucket = buckets.get(key) ?? { tokens: capacity, updatedAt: now }

    const elapsed = now - bucket.updatedAt
    const refilled = Math.floor(elapsed / refillIntervalMs)
    if (refilled > 0) {
        bucket.tokens = Math.min(capacity, bucket.tokens + refilled)
        bucket.updatedAt += refilled * refillIntervalMs
    }

    const allowed = bucket.tokens >= 1
    if (allowed) bucket.tokens -= 1
    buckets.set(key, bucket)
    return allowed
}

export const clearSocket = (socketId) => {
    for (const key of buckets.keys()) {
        if (key.startsWith(`${socketId}:`)) buckets.delete(key)
    }
}

export const resetRateLimits = () => {
    buckets.clear()
}
