import { config } from './config.js'
import { fetchPublicSettings } from './apiClient.js'

let cache = null
let override = null
let refreshTimer = null

const fallback = () => ({
    gameClockSeconds: config.gameClockSeconds,
    reconnectGraceSeconds: config.reconnectGraceSeconds,
    rankedEntryFee: 5,
})

const toSeconds = (value, fallbackValue) => {
    const parsed = Number(value)
    return Number.isFinite(parsed) && parsed >= 0 ? parsed : fallbackValue
}

export const getSettings = () => override ?? cache ?? fallback()

/**
 * Tests and local tooling can pin the values without an API call.
 */
export const setSettingsOverride = (values) => {
    override = values ? { ...fallback(), ...values } : null
}

const toInteger = (value, fallbackValue) => {
    const parsed = Number(value)
    return Number.isInteger(parsed) && parsed >= 0 ? parsed : fallbackValue
}

export const loadSettings = async () => {
    try {
        const data = await fetchPublicSettings()
        cache = {
            gameClockSeconds: toSeconds(data?.game_clock_seconds, config.gameClockSeconds),
            reconnectGraceSeconds: toSeconds(
                data?.reconnect_grace_seconds,
                config.reconnectGraceSeconds,
            ),
            rankedEntryFee: toInteger(data?.ranked_entry_fee, fallback().rankedEntryFee),
        }
    } catch (error) {
        console.error(`[Settings] Could not refresh public settings: ${error.message}`)
    }
    return getSettings()
}

export const startSettingsRefresh = (intervalMs = 5 * 60 * 1000) => {
    if (refreshTimer) return
    loadSettings()
    refreshTimer = setInterval(loadSettings, intervalMs)
    refreshTimer.unref?.()
}

export const stopSettingsRefresh = () => {
    if (refreshTimer) clearInterval(refreshTimer)
    refreshTimer = null
}

export const resetSettings = () => {
    stopSettingsRefresh()
    cache = null
    override = null
}
