const queue = new Map()
const disconnectTimers = new Map()

export const queueEntries = () => [...queue.values()]

export const getQueueEntry = (identityKey) =>
    identityKey ? (queue.get(identityKey) ?? null) : null

export const isQueued = (identityKey) => Boolean(identityKey && queue.has(identityKey))

export const addQueueEntry = (entry) => {
    if (!entry?.identityKey) return null
    const record = {
        identityKey: entry.identityKey,
        id: entry.id ?? null,
        nickname: entry.nickname ?? 'Jogador',
        rank: Number(entry.rank) || 0,
        balance: Number(entry.balance) || 0,
        joinedAt: Number(entry.joinedAt) || Date.now(),
        lastNotifiedAt: Number(entry.lastNotifiedAt) || 0,
    }
    queue.set(record.identityKey, record)
    return record
}

export const removeQueueEntry = (identityKey) => {
    const entry = queue.get(identityKey) ?? null
    if (entry) queue.delete(identityKey)
    return entry
}

export const clearRankedQueue = () => {
    for (const timer of disconnectTimers.values()) clearTimeout(timer)
    disconnectTimers.clear()
    queue.clear()
}

export const scheduleQueueDisconnect = (identityKey, delayMs, callback) => {
    cancelQueueDisconnect(identityKey)
    if (!identityKey) return
    const timer = setTimeout(() => {
        disconnectTimers.delete(identityKey)
        callback()
    }, Math.max(0, delayMs))
    timer.unref?.()
    disconnectTimers.set(identityKey, timer)
}

export const cancelQueueDisconnect = (identityKey) => {
    const timer = disconnectTimers.get(identityKey)
    if (timer) clearTimeout(timer)
    disconnectTimers.delete(identityKey)
}
