---
name: checkers-api-laravel
description: "API Laravel 13/PHP >=8.3/Sanctum/Pest 5/Pint/Boost do projecto Checkers, baseada no Lab 05: Form Requests, API Resources, #[Fillable], migrations, enums literais, rotas login/logout/users/me/metadata, jogos C/R/B/T e regras financeiras."
---

# API Laravel

## Base e convenções

- Seguir a estrutura herdada do Lab 05 e `api/AGENTS.md`.
- Usar `php artisan make:* --no-interaction`.
- Usar Form Requests para validação e API Resources para resposta.
- Usar o atributo `#[Fillable]`, com `HasApiTokens` em `User`.
- Usar factories/seeders e Pest feature tests.
- Correr `vendor/bin/pint --dirty --format agent` após PHP.
- Correr o Pest mais estreito que cobre a alteração.
- Não editar `api/AGENTS.md`, `api/CLAUDE.md`, `api/.agents/skills/` ou
  `api/.claude/skills/`; são geridos pelo Laravel Boost.

## Rotas existentes

Preservar os nomes da base:

- `POST /api/login`
- `POST /api/logout`
- `GET /api/users/me`
- `GET /api/metadata`
- `GET|POST|PUT|DELETE /api/games` e `/api/users`, mas no mínimo protegido por
  `auth:sanctum`; o role-based completo começa na Fase 1.
- `POST /api/register` é reservado à Fase 1.

## Modelo de jogos

Basear em `docs/modelo-dados.md` e manter os campos Lab 05:

- `player1_id` = brancas/creator
- `player2_id` = pretas
- `winner_id`
- `type`: `C` casual, `R` ranked, `B` bot, `T` tournament
- `status`: `PE`, `PL`, `E`, `I`
- `began_at`, `ended_at`, `total_time`
- `player1_moves`, `player2_moves`
- novos: `uuid`, `end_reason`, `entry_fee`, `prize`,
  ranks before/after, `moves`, `is_public`, `tournament_match_id`

Adicionar comentários explicativos aos valores enum.

## Consistência

- Qualquer alteração de saldo/rank/prémio usa `DB::transaction`.
- O livro-razão gera linhas append-only.
- Finalizar o mesmo jogo duas vezes não duplica efeitos.
- Endpoints internos usam `X-Service-Token` e são idempotentes.

## Carteira e pagamentos (Fases 2/6)

- Apenas `WalletService` altera saldos em runtime; cada alteração escreve uma
  transação com `balance_after` na mesma transação de base de dados.
- Débitos usam atualização condicional `balance >= amount`; não depender apenas
  de `lockForUpdate()` em SQLite.
- `PaymentGatewayService` envia euros e só `201` conclui uma operação. Nunca
  repetir automaticamente pedidos de pagamento.
- Respostas ambíguas deixam a transação `pending`; o livro-razão admin deve
  detetá-las e `payments:reconcile` só pode resolver após confirmação manual
  junto do gateway.
- Depósito/levantamento repetidos com a mesma chave e payload devolvem a
  transação original; payload diferente com a mesma chave é conflito.
- Ledger e estatísticas usam as colunas reais `amount`, `fee` e `euro_value`,
  não aliases legados.

## Torneios em tempo real (Fase 14)

- `GET /api/internal/tournaments/{id}/next-matches` devolve metadata do torneio,
  jogadores (rank/seed) e partidas `ready`/`in_progress`, incluindo rematch e
  `game_uuid`.
- `POST /api/internal/tournaments/{id}/matches/{match}/game` associa apenas
  jogos `T` públicos, em curso e com participantes/cores correspondentes.
- `POST /api/internal/tournaments/{id}/matches/{match}/walkover` executa o
  avanço, prémio e eliminação na mesma transação; retries não duplicam efeitos.
- `GET /api/internal/tournament-events?after_id={id}` é um feed interno
  append-only de alterações administrativas (`started`, `cancelled`).
- Settlement de jogo `T` inclui o resultado do torneio e prémios reais; a API
  mantém o único controlo do bracket, rank e carteira.

## Ficheiros Boost

Os skills instalados em `api/.agents/skills/laravel-best-practices/`,
`testing-best-practices/` e `api/.claude/skills/` continuam activos nas
respectivas áreas. Não os regenerar manualmente.
