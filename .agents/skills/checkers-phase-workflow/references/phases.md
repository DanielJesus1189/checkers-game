# Fases

## Fase 00 - Fundações e decisões

Concluída na base Lab 05:

- [x] Decisões e moeda
- [x] Modelo e contratos
- [x] Laravel Lab 05
- [x] Vue Lab 05
- [x] WebSocket Lab 05
- [x] Regras de Damas hardcoded no servidor WebSocket
- [ ] Confirmar tecnologia com o professor
- [ ] Primeiro deploy vazio na ESTG

## Fase 01 - API - Autenticação e utilizadores

Concluída:

- POST `/api/register`, login e logout com tokens Sanctum e limites de pedidos
- Perfil e recursos de utilizador com autorização por papel e propriedade
- Bloqueio de contas e revogação de tokens
- Alteração segura da password e expiração configurável dos tokens
- Enum de papel, photo_url, factories e seeders de demonstração
- Testes Pest, contrato da API e modelo de dados actualizados

## Fase 02 - Carteira

Concluída:

- tabelas `settings`, `wallets` (`CHECK (balance >= 0)`) e `transactions`
- `SettingsService` com cache de 5 min e fallback em `config/checkers.php`
- `GET /api/settings/public`, `GET /api/wallet`, `/api/wallet/transactions`
- `POST /api/wallet/deposit` e `/api/wallet/withdraw` com gateway simulado
- validação local de referências MBWAY/PAYPAL/IBAN/MB/VISA e valor 1–99
- depósito credita após `201`; levantamento debita antes e reverte falhas conhecidas
- idempotência por utilizador; resposta ambígua fica `pending` sem reenvio
- seeders coerentes e Pest: serviços, endpoint, depósito, levantamento, referências
- contrato da API, modelo de dados e decisões actualizados

## Fase 03 - Jogos e histórico

Concluída:

- tabela `games` convertida para Checkers com `bot_level` e índices em
  `player1_id`, `player2_id` e `ended_at`
- enums `GameType` (`C/R/B/T`), `GameStatus` (`PE/PL/E/I`) e `GameEndReason`,
  casts no model, relações, scopes e estados de factory
- `settings` com `rank_initial`, `rank_k` e `ranked_entry_fee`, expostos em
  `/api/settings/public`
- `WalletService` com `game_entry`, `game_prize` e `game_refund`, chaves de
  idempotência por `{user_id}:{purpose}:{uuid}` e `game_id` no ledger
- middleware `service.token` (`hash_equals`) e
  `GET /api/internal/auth/verify`
- `POST /api/internal/games`, `POST /api/internal/games/{uuid}/finish` e
  `POST /api/internal/games/{uuid}/cancel`: criação por `uuid`, cobrança
  ranked, Elo, prémio/reembolso, atualização atómica de estatuto e retries
  sem duplicar efeitos
- ranking `R`/`T`; dinheiro apenas em `R`; torneios `T` com hook de bracket
  para a Fase 4 dentro da transação de fecho
- rotas Lab 05 de escrita de jogos bloqueadas com `403`
- listagem pública, detalhe autorizado, `GET /api/users/me/games`,
  `GET /api/leaderboard` e `GET /api/players/{user}` com resources sem
  dados privados de terceiros
- seeders coerentes e Pest para autenticação de serviço, cobrança, Elo,
  prémios, reembolsos, concorrência, histórico e privacidade
- contrato da API, modelo de dados, decisões e referências de skills
  actualizados

Próxima fatia: Fase 04 — torneios, incluindo a implementação do hook de
bracket no fecho de jogos `T`.

## Fase 04 - Torneios

Tabelas de torneio ainda por criar.

## Fase 05 - Administração

Roles já preparados no modelo; resta gestão completa, settings,
estatísticas e ledger.

## Fase 06 - Frontend base, autenticação e carteira

Concluída:

- Vue com axios numa única instância, stores setup-style, guards e sessão restaurada.
- Páginas lazy-load de home, login, registo, perfil, carteira, 403 e 404.
- Navbar responsiva, saldo da carteira e logout.
- Perfil com dados, avatar por URL e alteração de password.
- Carteira com depósitos, levantamentos, preview, confirmação, idempotência e histórico.

## Fase 06 - Frontend base, auth e carteira

O layout Lab 05, stores e login já existem. O resto começa nesta fase.

## Fase 07 - Histórico, ranking e torneios

- Páginas `history/HistoryPage.vue`, `games/GameDetailPage.vue`,
  `leaderboard/LeaderboardPage.vue`, `players/PlayerProfilePage.vue` e
  `tournaments/{TournamentsPage,TournamentDetailPage,MyTournamentsPage}.vue`.
- Stores `games.js`, `leaderboard.js` e `tournaments.js`, com chamadas pela
  instância axios de `stores/api.js`.
- Componentes comuns para badges, links de jogador, filtros, tabela de prémios
  e bracket SVG; refresh de torneio manual, sem polling ou WebSocket.
- A QA manual está em `docs/qa-frontend.md`; limitações dos recursos API ficam
  registadas em `docs/contrato-api.md`.

## Fase 08 - Administração

- Dashboard, gestão de utilizadores, torneios, definições, livro-razão e
  auditoria em `frontend/src/pages/admin/`, protegidos por papel.
- Stores e componentes administrativos reutilizáveis; filtros na URL e estado
  administrativo limpo no logout.
- Não inventar séries diárias nem alterar a API nesta fase; documentar os gaps
  da API e validar os restantes fluxos em `docs/qa-frontend.md`.
- A fase só fecha depois da QA de administrador/jogador e do tratamento dos
  gaps da API registados.

## Fase 09 - Regras hardcoded do jogo

Concluída (corrigida para o estilo Lab 05):

- Regras em `websockets/state/game.js`, com as funções puras de tabuleiro e
  procura de jogadas em `websockets/state/checkers.js`; sem pacote partilhado.
- Game object mutável com `createGame`, `joinGame` e `getGames`, além de
  `createBoard`, `getLegalMoves`, `playMove` e `canOfferDraw`.
- Tabuleiro 1-32, movimentos de peão e dama, captura obrigatória e máxima,
  promoção, vitória, bloqueio e empates.
- 46 testes das regras em `websockets/state/game.test.js` com `node:test`, mais
  o teste de conexão existente; `docs/regras-do-jogo.md` actualizado.
- O frontend não implementa regras: filtra os `path` legais do snapshot por
  prefixo e inverte o tabuleiro na perspetiva das negras.

## Fase 10 - WebSockets - jogo casual

Concluída: lobby público, jogo casual com cores, turnos, relógio autoritativo,
reconexão com período de graça, empates, desistência, persistência best-effort e
frontend (`/games/lobby`, `/games/:id`). Testes de integração Socket.IO em
`websockets/test/game.test.js`. QA manual pendente em `docs/qa-websockets.md`.

## Fase 11 - Ranked

Próximo trabalho: fila/matchmaking ranked, cobrança da entrada via API
(`type: "R"`) e fecho com `settlement` (rank e prémio) propagado ao cliente.

## Fases 12-15

12 espectadores; 13 bot; 14 torneios em tempo real; 15 fecho, deploy,
dados, relatório e apresentação.


## Fase 12 - Espectadores
- Estado: implementada (base). Ver docs/progresso.md e docs/contrato-eventos.md.
- Fase 13: bot (casual público, sem rank/persistência de rank). Fase 14: torneios em tempo real (sempre públicos, reutilizam live/watch).
