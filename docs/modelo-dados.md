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
        integer balance
    }

    TRANSACTIONS {
        bigint id PK
        bigint user_id FK
        string type
        string status
        integer amount
        integer balance_after
        integer fee
        string idempotency_key UK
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

## Futuras tabelas

`wallets`, `transactions`, `tournaments`, `tournament_players`,
`tournament_matches`, `settings` e `admin_logs` seguem o modelo já decidido
em `docs/decisoes.md` e serão implementados nas fases 2, 4 e 5.
