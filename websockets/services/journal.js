import { mkdir, readFile, rename, writeFile } from 'node:fs/promises'
import path from 'node:path'
import { randomUUID } from 'node:crypto'

import { config } from './config.js'

let entries = []
let filePath = null

const atomicWrite = async (target, data) => {
    const dir = path.dirname(target)
    await mkdir(dir, { recursive: true })
    const tmp = path.join(dir, `${path.basename(target)}.${process.pid}.${randomUUID()}.tmp`)
    await writeFile(tmp, JSON.stringify(data, null, 2), 'utf8')
    await rename(tmp, target)
}

const save = async () => {
    if (filePath) await atomicWrite(filePath, { version: 1, entries })
}

export const initJournal = async ({ stateDir = config.stateDir, fileName = 'journal.json' } = {}) => {
    filePath = path.resolve(stateDir, fileName)
    await mkdir(path.dirname(filePath), { recursive: true })
    try {
        const parsed = JSON.parse(await readFile(filePath, 'utf8'))
        entries = Array.isArray(parsed?.entries) ? parsed.entries : []
    } catch (error) {
        if (error?.code !== 'ENOENT') {
            console.error(`[Journal] Could not load ${filePath}: ${error.message}`)
        }
        entries = []
    }
    return entries
}

export const journalEntries = () => structuredClone(entries)

export const addJournalEntry = async (entry) => {
    const record = {
        id: entry.id ?? entry.gameId,
        gameId: entry.gameId,
        players: entry.players,
        entryFee: entry.entryFee ?? 0,
        startedAt: entry.startedAt ?? new Date().toISOString(),
    }
    entries = entries.filter((existing) => existing.gameId !== record.gameId)
    entries.push(record)
    await save()
    return record
}

export const removeJournalEntry = async (gameId) => {
    const before = entries.length
    entries = entries.filter((entry) => entry.gameId !== gameId)
    if (entries.length !== before) await save()
}

export const resetJournal = async () => {
    entries = []
    if (filePath) await save()
}
