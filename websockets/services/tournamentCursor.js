import { mkdir, readFile, rename, writeFile } from 'node:fs/promises'
import path from 'node:path'
import { randomUUID } from 'node:crypto'

import { config } from './config.js'

let filePath = null
let cursor = 0

export const initTournamentCursor = async ({ stateDir = config.stateDir, fileName = 'tournament-events-cursor.json' } = {}) => {
    filePath = path.resolve(stateDir, fileName)
    try {
        const parsed = JSON.parse(await readFile(filePath, 'utf8'))
        cursor = Math.max(0, Number(parsed?.lastEventId) || 0)
    } catch (error) {
        if (error?.code !== 'ENOENT') {
            console.error(`[Tournaments] Could not load event cursor ${filePath}: ${error.message}`)
        }
        cursor = 0
    }
    return cursor
}

export const tournamentEventCursor = () => cursor

export const saveTournamentEventCursor = async (id) => {
    const next = Math.max(cursor, Number(id) || 0)
    cursor = next
    if (!filePath) return cursor

    const directory = path.dirname(filePath)
    await mkdir(directory, { recursive: true })
    const temporary = path.join(directory, `${path.basename(filePath)}.${process.pid}.${randomUUID()}.tmp`)
    await writeFile(temporary, JSON.stringify({ version: 1, lastEventId: cursor }), 'utf8')
    await rename(temporary, filePath)
    return cursor
}

export const resetTournamentCursor = async () => {
    cursor = 0
    if (filePath) {
        await saveTournamentEventCursor(0)
    }
}
