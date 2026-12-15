# Modelo de dados

Base: Lab 05, adaptado para Checkers. SQLite em WAL.

## Diagrama ER

```mermaid
erDiagram
    USERS ||--o{ GAMES : player1
    USERS ||--o{ GAMES : player2
    USERS ||--o{ GAMES : winner
    USERS ||--|| WALLETS : tem
    USERS ||--o{ TRANSACTIONS : movimenta
    USERS ||--o{ TOURNAMENT_PLAYERS : inscreve
    USERS ||--o{ ADMIN_LOGS : logs
    TOURNAMENTS ||--o{ TOURNAMENT_PLAYERS : tem
    TOURNAMENTS ||--o{ TOURNAMENT_MATCHES : tem
    TOURNAMENTS ||--o{ TOURNAMENT_EVENTS : emite
    TOURNAMENT_MATCHES ||--o{ GAMES : inclui_jogos_e_desforras
    SETTINGS {
        bigint id PK
        string key UK
        string type
        text value
    }
    ADMIN_LOGS {
        bigint id PK
        bigint admin_id FK
        string action
        string target_type
        bigint target_id
        json details "nullable"
        string ip "nullable"
        datetime created_at
    }

    USERS {
        bigint id PK
        string name
        string nickname UK
        string email UK
        string password
        string role "U | A"
        boolean blocked
        datetime blocked_at "nullable"
        text blocked_reason "nullable"
        bigint blocked_by "nullable, FK users"
        integer rank
        string photo_url "nullable"
        text admin_note "nullable"
        datetime deleted_at
    }

    GAMES {
        bigint id PK
        uuid uuid UK
        bigint player1_id FK "white / creator"
        bigint player2_id FK "black"
        bigint winner_id FK
        enum type "C R B T"
        string bot_level "nullable"
        enum status "PE PL E I"
        datetime began_at
        datetime ended_at
        decimal total_time
        integer player1_moves
        integer player2_moves
        enum end_reason
        integer entry_fee
        integer prize
        integer player1_rank_before
        integer player1_rank_after
        integer player2_rank_before
        integer player2_rank_after
        json moves
        boolean is_public
        bigint tournament_match_id FK
    }

    WALLETS {
        bigint id PK
        bigint user_id FK UK
        integer balance "CHECK >= 0"
        datetime created_at
        datetime updated_at
    }

    TRANSACTIONS {
        bigint id PK
        bigint user_id FK
        string type "deposit | withdrawal | reversal | game_entry | game_prize | game_refund | tournament_entry | tournament_refund | tournament_prize"
        string status "pending | completed | failed"
        integer amount "signed currency units"
        integer balance_after
        integer fee
        integer euro_value
        string payment_type "MBWAY | PAYPAL | IBAN | MB | VISA"
        string payment_reference
        bigint game_id
        bigint tournament_id
        string idempotency_key UK
        text failure_reason
        datetime created_at
        datetime updated_at
    }

    TOURNAMENTS {
        bigint id PK
        string name
        string status
        integer entry_fee
        integer max_players
        json prize_scheme
        integer pool
        datetime starts_at
        bigint created_by FK
        bigint winner_id FK
    }

    TOURNAMENT_PLAYERS {
        bigint tournament_id FK
        bigint user_id FK
        integer seed
        integer eliminated_round
    }

    TOURNAMENT_MATCHES {
        bigint id PK
        bigint tournament_id FK
        integer round
        integer position
        bigint player1_id FK
        bigint player2_id FK
        bigint winner_id FK
        bigint next_match_id FK
        string next_match_slot
        integer rematch_count
        string status
    }
    TOURNAMENT_EVENTS {
        bigint id PK
        bigint tournament_id FK
        string type
        json payload "nullable"
        datetime created_at
    }
```

## users

Campos herdados do Lab 05: `name`, `email`, `password`, timestamps.
A migration `2026_11_24_000000_add_checkers_columns_to_users_table.php`
acrescenta `nickname`, `role`, `blocked`, `rank` (por omissão `1000`) e soft
deletes. A migration da Fase 1 `2026_11_25_224715_add_photo_url_to_users_table.php`
acrescenta `photo_url` nullable. `nickname` e `email` são únicos; `role` é um enum
PHP com os valores `U` e `A`.

## games

O Lab 05 mantém `player1_id`, `player2_id`, `winner_id`, `began_at`,
`ended_at`, `total_time`, `player1_moves` e `player2_moves`.

- `player1_id`: jogador das brancas / creator.
- `player2_id`: jogador das pretas.
- `type`: `C` casual, `R` ranked, `B` bot, `T` tournament.
- `status`: `PE` pending, `PL` playing, `E` ended, `I` interrupted.
- `uuid`: chave única gerada pelo servidor WebSocket.
- `end_reason`: captured, blocked, resigned, timeout, abandoned,
  draw_agreed, draw_repetition, draw_20_moves ou draw_12_move_rule.
- `moves`: histórico serializado em JSON.
- `entry_fee/prize`: valores em Coins inteiros.
- ranks before/after: snapshots para Elo.
- `is_public`: jogos ranked/tournament são públicos; `C` e `B` podem ser privados.
- `bot_level`: dificuldade do bot em jogos `B` (nullable).
- `tournament_match_id`: ligação ao bracket da Fase 4 (nullable); várias linhas
  `games` podem apontar à mesma partida, uma por jogo/desforra. O `game_uuid`
  exposto para uma partida pronta é `null`; em curso identifica o jogo ativo e,
  quando terminada, o jogo mais recente.
- Enums PHP: `GameType`, `GameStatus` e `GameEndReason`, com casts no model.

A migration da Fase 3
`2026_11_27_215039_add_game_indexes_and_bot_level_to_games_table.php` acrescenta
`bot_level` e índices em `player1_id`, `player2_id` e `ended_at`. O índice
composto `(status, type)` e o `uuid` único já existiam na migration Lab 05.

## wallets

Criada pela migration `2026_11_25_232803_create_wallets_table.php` com SQL
explícito porque o SQLite não permite acrescentar `CHECK` a uma tabela já
existente. `user_id` é único, com `ON DELETE CASCADE`, e `balance` não pode ser
negativo. Toda a alteração de saldo passa por `WalletService`, que escreve
sempre a transação correspondente com `balance_after`.

## transactions

Criada pela migration `2026_11_25_232804_create_transactions_table.php`.
`type`: `deposit`, `withdrawal`, `reversal`, `game_entry`, `game_prize`,
`game_refund`, `tournament_entry`, `tournament_refund` ou `tournament_prize`.
`status`: `pending`, `completed` ou `failed`. `amount` é positivo
para entradas e negativo para saídas; `fee` é a comissão nas unidades
monetárias configuradas. `euro_value`,
`payment_type` e `payment_reference` descrevem operações de pagamento;
`game_id` liga movimentos ao jogo; `tournament_id` liga movimentos ao torneio.
`idempotency_key` é única
e guardada no formato `{user_id}:{chave}`; `failure_reason` explica falhas e
estados ambíguos. Índices por `(user_id, created_at)`, `(user_id, type)`,
`(user_id, status)` e `game_id`.
Levantamentos pendentes mantêm o débito reservado; uma rejeição confirmada
grava um movimento `reversal` em vez de apagar o débito original.

## settings

Criada pela migration `2026_11_25_232802_create_settings_table.php` e semeada
com `currency_name`, `currency_symbol`, `exchange_rate`, `fee_percent`,
`rank_initial`, `rank_k` e `ranked_entry_fee`. `SettingsService` lê com cache de
5 minutos e usa `config/checkers.php` como fallback; `put()` actualiza a linha e
invalida a cache. É a fonte de verdade em runtime para nome/símbolo monetário,
câmbio, comissão (editável, inicialmente 10 %), Elo e entrada ranked.

## Torneios e eventos

As tabelas `tournaments`, `tournament_players` e `tournament_matches` sustentam
o bracket; `tournament_events` é um feed append-only das alterações
administrativas de início/cancelamento consumidas pelo WebSocket com cursor.
`admin_logs` regista as ações administrativas. O WebSocket não é autoridade do
bracket, rank, saldo ou prémios.
