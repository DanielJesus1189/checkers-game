const toNumber = (value, fallback) => {
    const parsed = Number(value)
    return Number.isFinite(parsed) ? parsed : fallback
}

const parseOrigins = (value, fallback) => {
    const origins = String(value ?? '')
        .split(',')
        .map((origin) => origin.trim())
        .filter((origin) => origin && origin !== '*')
    return origins.length > 0 ? origins : fallback
}

const readEnv = () => ({
    port: toNumber(process.env.PORT, 3001),
    corsOrigins: parseOrigins(process.env.CORS_ORIGIN, ['http://localhost:5173']),
    apiUrl: (process.env.API_URL || process.env.API_BASE_URL || 'http://localhost:8000/api').replace(
        /\/+$/,
        '',
    ),
    serviceToken: process.env.SERVICE_TOKEN || '',
    gameClockSeconds: toNumber(process.env.GAME_CLOCK_SECONDS, 600),
    reconnectGraceSeconds: toNumber(process.env.RECONNECT_GRACE_SECONDS, 60),
    drawPolicy: process.env.DRAW_AGREEMENT_POLICY === 'free' ? 'free' : 'fpd',
    drawOfferCooldownMs: toNumber(process.env.DRAW_OFFER_COOLDOWN_MS, 10_000),
    resultRetentionMs: toNumber(process.env.RESULT_RETENTION_MS, 5 * 60 * 1000),
    persistenceAttempts: toNumber(process.env.PERSISTENCE_ATTEMPTS, 5),
    persistenceRetryDelayMs: toNumber(process.env.PERSISTENCE_RETRY_DELAY_MS, 80),
    requestTimeoutMs: toNumber(process.env.API_TIMEOUT_MS, 4000),
    rankedEnabled: process.env.RANKED_ENABLED !== 'false',
    matchRankWindow: toNumber(process.env.MATCH_RANK_WINDOW, 200),
    matchWindowStep: toNumber(process.env.MATCH_WINDOW_STEP, 50),
    matchWindowStepSeconds: toNumber(process.env.MATCH_WINDOW_STEP_SECONDS, 10),
    queueTimeoutSeconds: toNumber(process.env.QUEUE_TIMEOUT_SECONDS, 300),
    queueDisconnectGraceSeconds: toNumber(process.env.QUEUE_DISCONNECT_GRACE_SECONDS, 5),
    matchTickMs: toNumber(process.env.MATCH_TICK_MS, 1000),
    queueUpdateMs: toNumber(process.env.QUEUE_UPDATE_MS, 5000),
    stateDir: process.env.STATE_DIR || './data',
    apiRetryMaxBackoffSeconds: toNumber(process.env.API_RETRY_MAX_BACKOFF_SECONDS, 60),
    rankedStartAttempts: toNumber(process.env.RANKED_START_ATTEMPTS, 3),
    maxSpectatorsPerGame: toNumber(process.env.MAX_SPECTATORS_PER_GAME, 100),
    maxWatchingPerIdentity: toNumber(process.env.MAX_WATCHING_PER_IDENTITY, 3),
    maxBotGames: toNumber(process.env.MAX_BOT_GAMES, 10),
    botDelayMinMs: toNumber(process.env.BOT_DELAY_MIN_MS, 500),
    botDelayMaxMs: toNumber(process.env.BOT_DELAY_MAX_MS, 1200),
    tournamentsRealtimeEnabled: process.env.TOURNAMENTS_REALTIME_ENABLED === 'true',
    tournamentPollSeconds: toNumber(process.env.TOURNAMENT_POLL_SECONDS, 5),
    matchCheckinSeconds: toNumber(process.env.MATCH_CHECKIN_SECONDS, 120),
    tournamentCacheTtlMs: toNumber(process.env.TOURNAMENT_CACHE_TTL_MS, 2000),
})

export const config = readEnv()

export const resetConfig = () => {
    Object.assign(config, readEnv())
}

/**
 * Apply server options on top of the environment. Undefined values are ignored
 * so partial overrides keep the environment defaults.
 */
export const configure = (overrides = {}) => {
    const defined = Object.fromEntries(
        Object.entries(overrides).filter(([, value]) => value !== undefined),
    )

    if (defined.corsOrigins) {
        config.corsOrigins = parseOrigins(defined.corsOrigins, config.corsOrigins)
        delete defined.corsOrigins
    }

    Object.assign(config, defined)
}
