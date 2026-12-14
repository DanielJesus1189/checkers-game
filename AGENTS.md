# Checkers (DAD 2026/27)

Plataforma distribuída de Damas portuguesas: Laravel + SQLite, Node + Socket.IO
e Vue 3. A base oficial do código é o Lab 05 (`base/lab05-multiplayer-websockets/`);
a pasta `base/` é temporária e deve ser removida depois da migração.

## Precedência

1. Este ficheiro e `.agents/skills/` prevalecem para trabalho do projecto.
2. `api/AGENTS.md` prevalece para detalhes Laravel/Boost dentro de `api/`.
3. Nunca editar ficheiros geridos pelo Laravel Boost em `api/.agents/`,
   `api/.claude/`, `api/AGENTS.md` ou `api/CLAUDE.md`.

## Layout

- `api/`: Laravel 13, PHP >= 8.3, Sanctum, Pest 5, Pint, Boost.
- `websockets/`: Node >= 22.18, Socket.IO 4.8, ES modules.
- `frontend/`: Vue 3.5, Vite 8, Pinia 4, Vue Router 5, Tailwind 4,
  shadcn-vue, vue-sonner e JavaScript.
- As regras de Damas portuguesas estão hardcoded em
  `websockets/state/game.js` (com o auxiliar puro `websockets/state/checkers.js`);
  o servidor WebSocket é a autoridade e não há pacote partilhado nem regrasets
  configuráveis.
- `docs/`: decisões, contratos e progresso.

## Skills

| Skill | Quando |
|---|---|
| `checkers-project-overview` | contexto, arquitectura e requisitos |
| `checkers-phase-workflow` | fases 0-15 e próximo trabalho |
| `checkers-api-laravel` | API Laravel, recursos, migrations e testes |
| `checkers-payment-gateway` | depósitos e levantamentos |
| `checkers-game-rules` | regras hardcoded das Damas portuguesas |
| `checkers-websocket-server` | Socket.IO, jogos e torneios em tempo real |
| `checkers-vue-frontend` | SPA, Pinia, componentes shadcn-vue e router |
| `checkers-delivery` | entrega, deploy e apresentação |

## Regras globais

- O servidor WebSocket é autoridade sobre o estado do jogo.
- Dinheiro e rank só mudam na API em transações atómicas e idempotentes.
- Não implementar fases futuras enquanto uma fase não estiver fechada.
- O servidor WebSocket é a autoridade da única regraset hardcoded em
  `websockets/state/game.js`; o frontend consome o estado e os eventos do
  servidor, sem implementar regras.
- Actualizar `docs/contrato-api.md` e `docs/contrato-eventos.md` sempre que
  rotas ou eventos mudarem.
- Idioma da aplicação: **Português (Portugal, pt-PT)**. Texto visível ao
  utilizador (UI, erros/validações da API e WebSocket, seeds, emails) em pt-PT;
  usar `docs/glossario.md`. Identificadores técnicos (código, rotas, campos JSON,
  enums, colunas BD, eventos Socket.IO, códigos de erro, env vars) ficam em inglês.
- Moeda virtual: **Coins** (singular **1 Coin**). Nunca hard-codar nomes/abreviaturas antigas da moeda;
  ler o nome/símbolo das definições.
- Validar via `php artisan test --compact`, Pint, `npm run lint`, `npm run build`
  e os testes mais estreitos aplicáveis.
