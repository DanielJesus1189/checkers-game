/**
 * Pure ranked matchmaking. Returns the best compatible pair or null.
 * Each entry needs { identityKey, rank, joinedAt } where joinedAt is ms.
 */
export const currentWindow = (joinedAt, nowMs, config) => {
    const waitedSeconds = Math.max(0, (nowMs - joinedAt) / 1000)
    const steps = Math.floor(waitedSeconds / Math.max(1, config.matchWindowStepSeconds))
    return config.matchRankWindow + steps * config.matchWindowStep
}

export const findMatch = (queue, nowMs, config) => {
    if (!Array.isArray(queue) || queue.length < 2) return null

    const entries = queue.map((entry) => ({
        ...entry,
        rank: Number.isFinite(Number(entry.rank)) ? Number(entry.rank) : 0,
        window: currentWindow(entry.joinedAt, nowMs, config),
        waitedMs: Math.max(0, nowMs - entry.joinedAt),
    }))

    let best = null

    for (let i = 0; i < entries.length; i += 1) {
        for (let j = i + 1; j < entries.length; j += 1) {
            const a = entries[i]
            const b = entries[j]
            if (a.identityKey === b.identityKey) continue

            const diff = Math.abs(a.rank - b.rank)
            if (diff > a.window || diff > b.window) continue

            const minWaited = Math.min(a.waitedMs, b.waitedMs)
            const maxWaited = Math.max(a.waitedMs, b.waitedMs)
            const candidate = { a, b, diff, maxWaited, minWaited }

            if (
                !best ||
                candidate.diff < best.diff ||
                (candidate.diff === best.diff && candidate.maxWaited > best.maxWaited) ||
                (candidate.diff === best.diff &&
                    candidate.maxWaited === best.maxWaited &&
                    candidate.minWaited > best.minWaited)
            ) {
                best = candidate
            }
        }
    }

    if (!best) return null
    // Keep the longest-waiting player first for deterministic color assignment upstream.
    return best.a.waitedMs >= best.b.waitedMs
        ? [best.a.identityKey, best.b.identityKey]
        : [best.b.identityKey, best.a.identityKey]
}
