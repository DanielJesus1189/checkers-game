# Modelo Laravel base

## users

Campos Lab 05: `name`, `email`, `password`, timestamps.
Adicionar pela migration nova:
`nickname`, `role(A|U)`, `blocked`, `rank`, `photo_url`, `deleted_at`.

## games

Campos Lab 05:
`player1_id`, `player2_id`, `winner_id`, `type`, `status`, `began_at`,
`ended_at`, `total_time`, `player1_moves`, `player2_moves`.

O Lab 05 usa enums letter-coded:

- type: `C`, `R`, `B`, `T`
- status: `PE`, `PL`, `E`, `I`

Checkers acrescenta:
`uuid`, `bot_level`, `end_reason`, `entry_fee`, `prize`, `player1_rank_before`,
`player1_rank_after`, `player2_rank_before`, `player2_rank_after`, `moves`,
`is_public`, `tournament_match_id`.

Os enums PHP são `GameType`, `GameStatus` e `GameEndReason`, com casts no
model. A Fase 3 acrescentou índices em `player1_id`, `player2_id` e
`ended_at`, mantendo o `uuid` único e o índice `(status, type)` da base.

## wallets

`user_id` único com cascata; `balance` inteiro em Coins com
`CHECK (balance >= 0)` criado explicitamente no SQLite. Só `WalletService`
altera saldos e sempre escreve a transação com `balance_after`.

## transactions

`type` `deposit|withdrawal|reversal|game_entry|game_prize|game_refund`,
`status` `pending|completed|failed`, `amount` com sinal, `balance_after`,
`fee`, `euro_value`, `payment_type`, `payment_reference`, `game_id`,
`tournament_id`, `idempotency_key` única (`{user_id}:{chave}`) e
`failure_reason`. Índices por utilizador/estado/tipo e `game_id`. Os jogos
usam chaves `game-entry:{uuid}`, `game-prize:{uuid}` e `game-refund:{uuid}`.

## settings

`key` única, `type`, `value`. `SettingsService` usa cache de 5 minutos e
`config/checkers.php` como fallback; a tabela é a fonte de verdade em runtime
para `exchange_rate`, `fee_percent`, `rank_initial`, `rank_k` e
`ranked_entry_fee`.
