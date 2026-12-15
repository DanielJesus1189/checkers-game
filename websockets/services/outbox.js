import { mkdir, readFile, rename, writeFile } from 'node:fs/promises'
import path from 'node:path'
import { randomUUID } from 'node:crypto'

import { config } from './config.js'

const emptyState = () => ({ version: 1, entries: [], deadLetter: [] })

let state = emptyState()
let filePath = null
let timer = null
let processing = false
let processor = null

const now = () => Date.now()

const ensureDir = async (dir) => {
    await mkdir(dir, { recursive: true })
}

const atomicWrite = async (target, data) => {
    const dir = path.dirname(target)
    await ensureDir(dir)
    const tmp = path.join(dir, `${path.basename(target)}.${process.pid}.${randomUUID()}.tmp`)
    await writeFile(tmp, JSON.stringify(data, null, 2), 'utf8')
    await rename(tmp, target)
}

const load = async () => {
    if (!filePath) return state
    try {
        const raw = await readFile(filePath, 'utf8')
        const parsed = JSON.parse(raw)
        state = {
            version: 1,
            entries: Array.isArray(parsed?.entries) ? parsed.entries : [],
            deadLetter: Array.isArray(parsed?.deadLetter) ? parsed.deadLetter : [],
        }
    } catch (error) {
        if (error?.code === 'ENOENT') {
            state = emptyState()
        } else {
            console.error(`[Outbox] Could not load ${filePath}: ${error.message}`)
            state = emptyState()
        }
    }
    return state
}

const save = async () => {
    if (!filePath) return
    await atomicWrite(filePath, state)
}

const backoffMs = (attempts) => {
    const base = Math.min(
        config.apiRetryMaxBackoffSeconds * 1000,
        1000 * 2 ** Math.max(0, attempts - 1),
    )
    const jitter = Math.floor(Math.random() * 250)
    return Math.min(config.apiRetryMaxBackoffSeconds * 1000, base + jitter)
}

/**
 * Only outcomes that cannot change by retrying are dead-lettered. A missing or
 * interrupted game on finish needs manual review (loud log, file retained).
 * 401/403 are service-token configuration problems, so they keep retrying with
 * the capped backoff instead of silently dropping a money operation.
 */
const isDefinitiveFailure = (error) => {
    const status = error?.status
    if (status === 404 || status === 409) return { definitive: true, reason: 'conflict' }
    if (status === 422) return { definitive: true, reason: 'validation' }
    return { definitive: false, reason: null }
}

export const initOutbox = async ({ stateDir = config.stateDir, fileName = 'outbox.json' } = {}) => {
    filePath = path.resolve(stateDir, fileName)
    await ensureDir(path.dirname(filePath))
    await load()
    return state
}

export const getOutboxState = () => structuredClone(state)

export const enqueueOutbox = async (entry) => {
    const record = {
        id: randomUUID(),
        attempts: 0,
        nextAttemptAt: now(),
        createdAt: new Date().toISOString(),
        ...entry,
    }
    // De-duplicate by type+gameId to keep retries idempotent and bounded in file size.
    state.entries = state.entries.filter(
        (existing) => !(existing.type === record.type && existing.gameId === record.gameId),
    )
    state.entries.push(record)
    await save()
    schedule(0)
    return record
}

export const removeOutboxEntry = async (id) => {
    const before = state.entries.length
    state.entries = state.entries.filter((entry) => entry.id !== id)
    if (state.entries.length !== before) await save()
}

const moveToDeadLetter = async (entry, error, reason) => {
    state.entries = state.entries.filter((item) => item.id !== entry.id)
    state.deadLetter.push({
        ...entry,
        deadLetterAt: new Date().toISOString(),
        reason,
        lastError: error?.message ?? String(error),
        lastStatus: error?.status ?? null,
        lastData: error?.data ?? null,
    })
    await save()
    console.error(
        `[Outbox] Moved ${entry.type} ${entry.gameId} to dead-letter (${reason}): ${error?.message ?? error}`,
    )
}

const processDue = async () => {
    if (processing || !processor) return
    processing = true
    try {
        // Reload-free: state is in memory and persisted on every mutation.
        const due = state.entries
            .filter((entry) => entry.nextAttemptAt <= now())
            .sort((a, b) => a.nextAttemptAt - b.nextAttemptAt)

        for (const entry of due) {
            const current = state.entries.find((item) => item.id === entry.id)
            if (!current) continue
            try {
                const result = await processor(current)
                if (result?.ok) {
                    await removeOutboxEntry(current.id)
                    continue
                }
                // processor may ask to keep pending without counting as hard failure
                current.attempts += 1
                current.nextAttemptAt = now() + backoffMs(current.attempts)
                current.lastError = result?.error?.message ?? 'unknown'
                current.lastStatus = result?.error?.status ?? null
                await save()
            } catch (error) {
                const definitive = isDefinitiveFailure(error)
                if (definitive.definitive) {
                    // Processors must classify safe cancellation retries; failed finishes stay visible here.
                    await moveToDeadLetter(current, error, definitive.reason)
                    continue
                }
                current.attempts += 1
                current.nextAttemptAt = now() + backoffMs(current.attempts)
                current.lastError = error?.message ?? String(error)
                current.lastStatus = error?.status ?? null
                await save()
            }
        }
    } finally {
        processing = false
        scheduleNext()
    }
}

const scheduleNext = () => {
    if (!processor) return
    if (state.entries.length === 0) return
    const nextAt = Math.min(...state.entries.map((entry) => entry.nextAttemptAt))
    schedule(Math.max(0, nextAt - now()))
}

const schedule = (delayMs) => {
    if (!processor) return
    if (timer) clearTimeout(timer)
    timer = setTimeout(() => {
        timer = null
        void processDue()
    }, Math.min(delayMs, 30_000))
    timer.unref?.()
}

export const startOutboxWorker = (fn) => {
    processor = fn
    schedule(0)
}

export const stopOutboxWorker = async () => {
    processor = null
    if (timer) clearTimeout(timer)
    timer = null
    // Wait for in-flight processing to finish to avoid losing a write.
    for (let i = 0; i < 50 && processing; i += 1) {
        await new Promise((resolve) => setTimeout(resolve, 10))
    }
}

export const flushOutbox = async () => {
    if (filePath) await save()
}

export const resetOutbox = async () => {
    await stopOutboxWorker()
    state = emptyState()
    if (filePath) await save()
}
