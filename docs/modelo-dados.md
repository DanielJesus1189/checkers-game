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
    TOURNAMENTS ||--o{ TOURNAMENT_PLAYERS : tem
    TOURNAMENTS ||--o{ TOURNAMENT_MATCHES : tem
    TOURNAMENT_MATCHES ||--o| GAMES : cria
    SETTINGS {
        bigint id PK
        string key UK
        string type
        text value
    }

    USERS {
        bigint id PK
        string name
        string nickname UK
        string email UK
        string password
        string role "player | admin"
        boolean blocked
        integer rank
        string avatar "nullable"
        datetime deleted_at
    }

    GAMES {
        bigint id PK
        uuid uuid UK
        bigint player1_id FK "white / creator"
        bigint player2_id FK "black"
        bigint winner_id FK
        enum type "C R B T"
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
        string type "deposit | withdrawal | reversal"
        string status "pending | completed | failed"
        integer amount "signed DC"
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
    }

    TOURNAMENT_PLAYERS {
        bigint tournament_id FK
        bigint user_id FK
        integer seed
    }

    TOURNAMENT_MATCHES {
        bigint id PK
        bigint tournament_id FK
        integer round
        integer position
        bigint game_id FK
        string status
    }
```

## users

Campos herdados do Lab 05: `name`, `email`, `password`, timestamps.
A migration `2026_11_24_000000_add_checkers_columns_to_users_table.php`
acrescenta `nickname`, `role`, `blocked`, `rank` (por omissão `1000`) e soft
deletes. A migration da Fase 1 `2026_11_25_224715_add_avatar_to_users_table.php`
acrescenta `avatar` nullable. `nickname` e `email` são únicos; `role` é um enum
PHP com os valores `player` e `admin`.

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
- `entry_fee/prize`: valores em DC inteiros.
- ranks before/after: snapshots para Elo.
- `is_public`: jogos ranked/tournament são públicos.

## wallets

Criada pela migration `2026_11_25_232803_create_wallets_table.php` com SQL
explícito porque o SQLite não permite acrescentar `CHECK` a uma tabela já
existente. `user_id` é único, com `ON DELETE CASCADE`, e `balance` não pode ser
negativo. Toda a alteração de saldo passa por `WalletService`, que escreve
sempre a transação correspondente com `balance_after`.

## transactions

Criada pela migration `2026_11_25_232804_create_transactions_table.php`.
`type`: `deposit`, `withdrawal` ou `reversal`. `status`: `pending`, `completed`
ou `failed`. `amount` é positivo para entradas e negativo para saídas; `fee`
é a comissão em DC. `euro_value`, `payment_type` e `payment_reference` descrevem
operações de pagamento; `game_id` e `tournament_id` ficam disponíveis para o
fecho de jogos/torneios. `idempotency_key` é única e guardada no formato
`{user_id}:{chave}`; `failure_reason` explica falhas e estados ambíguos.
Índices por `(user_id, created_at)`, `(user_id, type)` e `(user_id, status)`.

## settings

Criada pela migration `2026_11_25_232802_create_settings_table.php` e semeada
com `currency_name`, `currency_symbol`, `exchange_rate` e `fee_percent`.
`SettingsService` lê com cache de 5 minutos e usa `config/checkers.php` como
fallback; `put()` actualiza a linha e invalida a cache. É a fonte de verdade em
runtime para câmbio e comissão.

## Futuras tabelas

`tournaments`, `tournament_players`, `tournament_matches` e `admin_logs` seguem
o modelo já decidido em `docs/decisoes.md` e serão implementados nas fases 4 e 5.
`games` e `users` já existem; `wallets`, `transactions` e `settings` foram
implementados na Fase 2.
