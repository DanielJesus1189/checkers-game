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

- Guardar o token em `sessionStorage` sob `token`, conforme a regra de sessão
  do projecto; não cachear o utilizador entre separadores.
- Restaurar sessão com `_firstRoute`, `reloadLocalToken()` e `loadCurrentUser()`.
- POST `/api/login` gera o token; GET `/api/users/me` devolve o utilizador.
- POST `/api/logout` revoga o token atual.
- A API usa `Authorization: Bearer <token>`.

## Socket.IO

- URLs: `VITE_WS_BASE_URL`, `VITE_API_BASE_URL`, `VITE_WEB_BASE_URL`.
- `socket` store mantém `joined`, `connected`, `identity`, `guestKey`,
  `activeGameId`, `emitJoin`, `emitLeave`, `handleConnection`.
- Em `connect`, emitir `join` com o Sanctum token (`sessionStorage.token`) e/ou a
  `guestKey` de `sessionStorage`. Sem token, entra como convidado.
- Guardar a `guestKey` devolvida em `joined` sob `checkers.guestKey`; reenviá-la
  em reloads para retomar o lugar.
- No logout emitir `leave`, limpar a sessão e voltar a entrar como convidado.
- Reagir a `joined`, `auth-error`, `games`, `game-change`, `game-error`,
  `game-over`, `draw-offered`, `draw-declined`, `player-disconnected` e
  `player-reconnected`.

## Jogo

O frontend apresenta o estado e envia comandos ao WebSocket; não importa nem
implementa regras de jogo. O servidor aplica a única regraset hardcoded em
`websockets/state/game.js`.

- Realçar os destinos de uma peça filtrando os `path` das jogadas legais
  recebidas no snapshot do servidor pelo prefixo `[origem]`.
- Guiar capturas passo a passo filtrando os mesmos `path` pelo prefixo já
  escolhido (`[origem, ...aterragens]`); só no fim se envia o `path` completo.
- O cliente não calcula jogadas, capturas, promoções nem fins de jogo.
- Para a perspetiva das negras, inverter o tabuleiro na apresentação
  (`lib/board.js`), sem alterar a numeração 1-32 nem o estado do servidor.
- Apresentar em pt-PT as mensagens correspondentes aos códigos de erro
  devolvidos pelo servidor.

## Fase 10 — jogo casual em tempo real

- Rotas: `/games/lobby` (`game-lobby`), `/games/:id` (`live-game`) e
  `/games/history/:id` (`game-detail`, detalhe persistido da API).
- Páginas: `pages/games/GameLobbyPage.vue` e `pages/games/LiveGamePage.vue`;
  tabuleiro em `components/games/CheckersBoard.vue`.
- O lobby usa `get-games`, `create-game`, `cancel-game`, `join-game`; ao entrar
  num jogo a rota passa para `live-game`.
- A página ao vivo pede `rejoin-game` no mount e quando `joined` fica verdadeiro;
  liga listeners de `game-change`, `game-over`, `game-error`, empates e
  desconexão, e remove-os no unmount.
- O snapshot traz `players`, `board`, `turn`, `clocks`, `moveNumber`, `lastMove`,
  `history`, `draw`, `result`, `you.color` e `legalMoves` só para quem joga.
- O relógio apresenta-se com `serverNow` e anima localmente; o valor oficial é
  sempre o do servidor.
- Usar `ConfirmDialog` para desistir; `vue-sonner` para erros/avisos. Texto em
  pt-PT via `lib/labels.js` e formatação em `lib/formatters.js`.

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
- Limitações conhecidas: estatísticas sem séries temporais, criação sem papel,
  ausência de logs de torneios e divergência na
  validação/pagamento dos esquemas de prémios.


## Fase 12 (espectadores)
- Rotas públicas: `/games/live` (lista) e `/games/:id/watch` (assistir só leitura).
- Store socket: `liveGames`, `watchingGameId`, `spectatorCounts`, `requestLiveGames/stopLiveGames/watchGame/unwatchGame`.
- `LiveGamePage.vue` redireciona não-jogador para watch; `WatchGamePage.vue` redireciona jogador para play.
- CheckersBoard em modo leitura: `disabled=true`, `legalMoves=[]`.
- Fase 13: jogos bot aparecem como casual público; sem wallet/rank. Fase 14: torneios reutilizam live/watch.

## Fase 14 — torneios em tempo real

- O store `socket.js` acompanha partidas pendentes, confirmação de presença,
  bracket, settlement, saldo e resultados pessoais do torneio.
- `TournamentMatchBanner.vue` mostra adversário, ronda, prazo ajustado pelo
  relógio do servidor, estado do check-in e desforras.
- `TournamentDetailPage.vue` subscreve o bracket, oferece check-in, destaca a
  partida do utilizador e liga para assistir partidas públicas.
- Jogos `type: 'tournament'` mostram contexto do torneio e não apresentam ações
  de proposta de empate. O frontend não implementa regras nem calcula prémios.
- Nome/símbolo monetário vêm das definições; mensagens visíveis em pt-PT.

## Carteira e pagamentos (Fases 2/6)

- `/wallet` é protegida por autenticação; usar a instância Axios única e as
  stores `wallet` e `settings`.
- Depósito/levantamento validam localmente os cinco formatos de referência,
  apresentam pré-visualização inteira com `exchange_rate`/`fee_percent` e usam
  `ConfirmDialog` antes do envio.
- Montantes são renderizados com `CurrencyAmount`; nome/símbolo vêm das
  definições, sem rótulos monetários hard-coded.
- Cada tentativa cria `Idempotency-Key`; conservar a mesma chave se o resultado
  da chamada for ambíguo. Mostrar estado pendente e nunca reenviar com uma chave
  nova até reconciliação.
- O histórico inclui filtros, paginação, comissão, valor em euros, saldo após,
  estado e referências mascaradas. Atualizar o saldo após operações e
  `wallet-updated`.
