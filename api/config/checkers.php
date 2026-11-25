<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Checkers: valores de negócio (arranque)
    |--------------------------------------------------------------------------
    |
    | Espelho dos valores por omissão de docs/decisoes.md. Depois da Fase 1,
    | a tabela `settings` é a fonte de verdade em runtime; estes valores
    | servem de fallback e para seeders.
    |
    */

    'currency' => [
        'name' => env('CHECKERS_CURRENCY_NAME', 'Dama Coins'),
        'symbol' => env('CHECKERS_CURRENCY_SYMBOL', 'DC'),
        'exchange_rate' => (int) env('CHECKERS_EXCHANGE_RATE', 10),
    ],

    'fee_percent' => (int) env('CHECKERS_FEE_PERCENT', 10),

    'rank' => [
        'initial' => (int) env('CHECKERS_RANK_INITIAL', 1000),
        'k' => (int) env('CHECKERS_RANK_K', 32),
    ],

    'ranked' => [
        'entry_fee' => (int) env('CHECKERS_RANKED_ENTRY_FEE', 5),
    ],

    'game' => [
        'clock_seconds' => (int) env('CHECKERS_GAME_CLOCK_SECONDS', 600),
        'reconnect_grace_seconds' => (int) env('CHECKERS_RECONNECT_GRACE_SECONDS', 60),
    ],

    'tournament' => [
        'default_players' => (int) env('CHECKERS_TOURNAMENT_DEFAULT_PLAYERS', 8),
        'entry_fee' => (int) env('CHECKERS_TOURNAMENT_ENTRY_FEE', 10),
    ],

    'gateway' => [
        'url' => env('CHECKERS_GATEWAY_URL', 'https://dad-payments-api.vercel.app'),
        'connect_timeout' => (int) env('CHECKERS_GATEWAY_CONNECT_TIMEOUT', 3),
        'timeout' => (int) env('CHECKERS_GATEWAY_TIMEOUT', 10),
    ],

    // Credencial servidor-a-servidor usada pelos endpoints /api/internal/*.
    'service_token' => env('SERVICE_TOKEN'),

];
