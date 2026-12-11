---
name: checkers-vue-frontend
description: "Frontend Vue 3.5/Vite 8/Pinia 4/Router 5/Tailwind 4/shadcn-vue/vue-sonner baseado no Lab 05: páginas em src/pages, stores setup-style, inject socket/api, token persistido, guards requiresAuth, Socket.IO e JavaScript."
---

# Frontend Vue

## Stack e estrutura

- JavaScript; não usar TypeScript.
- `src/pages/<area>/<Page>.vue`
- `src/stores/api.js`, `auth.js`, `socket.js`, `game.js`
- `src/components/ui/` para componentes shadcn-vue.
- `src/components/game/` fica reservado ao tabuleiro real nas fases futuras.
- `src/main.js`: cria `appSettings`, axios base, Socket.IO e injeta `socket` e `appSettings`.
- `vite.config.js`: alias `@`.
- vue-sonner para sucesso/erro; não substituir by alert().

## Autenticação

- Guardar o token em `localStorage` sob `token`; não cachear o utilizador.
- Restaurar sessão com `_firstRoute`, `reloadLocalToken()` e `loadCurrentUser()`.
- POST `/api/login` gera o token; GET `/api/users/me` devolve o utilizador.
- POST `/api/logout` revoga o token atual.
- A API usa `Authorization: Bearer <token>`.

## Socket.IO

- URLs: `VITE_WS_BASE_URL`, `VITE_API_BASE_URL`, `VITE_WEB_BASE_URL`.
- `socket` store mantém `joined`, `connected`, `emitJoin`, `emitLeave`,
  `handleConnection`.
- Em `connect`, emitir `join` com o Sanctum token; nunca enviar o utilizador.
- No logout emitir `leave` e limpar a sessão.
- Reagir a `auth-error`, `join-confirmed`, `games`, `game-change`,
  `game-error` e `game-over`.

## Jogo

O frontend apresenta o estado e envia comandos ao WebSocket; não importa nem
implementa regras de jogo. O servidor aplica a única regraset hardcoded.

## Fase 7 — histórico, ranking e torneios

- Páginas: `pages/history/HistoryPage.vue`, `pages/games/GameDetailPage.vue`,
  `pages/leaderboard/LeaderboardPage.vue`, `pages/players/PlayerProfilePage.vue`
  e as páginas `TournamentsPage.vue`, `TournamentDetailPage.vue` e
  `MyTournamentsPage.vue` em `pages/tournaments/`.
- Stores setup-style: `stores/games.js`, `stores/leaderboard.js` e
  `stores/tournaments.js`; chamadas REST permanecem na instância axios única
  de `stores/api.js`.
- Componentes comuns reutilizáveis ficam em `components/common/`: badges de
  resultado/tipo/status, `RankChange`, `PlayerLink`, `FilterBar`,
  `PrizeSchemeTable`, `BracketView` e `BracketMatch`.
- O histórico mantém filtros na query string com `composables/useUrlFilters.js`.
  Estado de histórico, posição própria, inscrições e carteira é limpo no logout.
- Os torneios são actualizados manualmente; não adicionar sockets ou polling
  antes da fase 14. Brackets são HTML/CSS/SVG sem dependência adicional.

## Fase 8 — Administração

- Rotas `/admin` protegidas por `requiresAuth` e `requiresRole: 'admin'`;
  páginas lazy-loaded em `pages/admin/` dentro de `layouts/AdminLayout.vue`.
- `stores/admin.js` mantém estatísticas, utilizadores, definições, torneios,
  livro-razão, reconciliação, transações e auditoria; limpar tudo no logout.
- APIs administrativas ficam na instância axios única de `stores/api.js`.
- Componentes administrativos comuns em `components/admin/`; reutilizar
  `CurrencyAmount`, `ConfirmDialog`, `PageHeader`, `FilterBar` e paginação.
- Filtros administrativos sincronizados com a query string. Não inventar séries
  diárias que a API não fornece; exportar CSV com o Bearer token.
- Limitações conhecidas: estatísticas sem séries temporais, CSV sem aplicar
  filtros, criação sem papel, ausência de logs de torneios e divergência na
  validação/pagamento dos esquemas de prémios.
