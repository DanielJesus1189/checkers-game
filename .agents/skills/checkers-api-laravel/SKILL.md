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

## Ficheiros Boost

Os skills instalados em `api/.agents/skills/laravel-best-practices/`,
`testing-best-practices/` e `api/.claude/skills/` continuam activos nas
respectivas áreas. Não os regenerar manualmente.
