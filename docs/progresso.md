# Progresso do projeto

Atualizado a cada tarefa. Uma fase só fecha quando todos os critérios de conclusão estão cumpridos.

## Fase 00 — Fundações e decisões

- [x] Definir nome da moeda virtual e taxa de câmbio
- [x] Definir fórmula do rank e rank inicial
- [x] Definir valores de entrada dos jogos ranked e esquema de prémios
- [x] Definir formato dos torneios (jogadores, bracket, prémios por fase)
- [x] Desenhar o modelo de dados (`docs/modelo-dados.md`)
- [x] Definir o contrato da API (`docs/contrato-api.md`)
- [x] Definir o contrato de eventos Socket.IO (`docs/contrato-eventos.md`)
- [x] Registar decisões e justificações (`docs/decisoes.md`)
- [x] Criar estrutura base a partir do Lab 05: Laravel, Vue e Node + Socket.IO
- [x] Configurar SQLite em WAL, Sanctum, CORS, gateway, `SERVICE_TOKEN`
- [x] Definir uma única regraset hardcoded no servidor WebSocket
- [x] Frontend preparado para verificar a API e o servidor WebSocket
- [ ] Confirmar com o professor qualquer substituição de tecnologia
- [ ] Primeiro deploy vazio na ESTG (assim que houver acesso)

**Critérios de conclusão**
- [x] Existe um diagrama de dados e uma lista de endpoints
- [x] Os 3 projetos arrancam localmente
- [x] Decisões registadas em `docs/decisoes.md`

### Migração para Lab 05 (24/11/2026)

- [x] API rebaseada no Lab 05
- [x] Endpoints `login`, `logout`, `users/me`, `metadata` preservados
- [x] Rotas `games` e `users` protegidas por Sanctum
- [x] Esquema `games` convertido para Checkers com enums literais
- [x] Frontend rebaseado no Lab 05 e páginas de memória removidas
- [x] WebSocket reestruturado em `server.js`, `events/`, `state/`
- [x] Laravel: `migrate:fresh --seed` e suite completa passam
- [x] Pint: código PHP limpo
- [x] WebSocket: lint e testes passam; token válido junta-se e token inválido recebe `auth-error`
- [x] Frontend: lint e build passam
- [x] API metadata, CORS, login, `/users/me` e tokens Sanctum verificados
- [x] Frontend: login via browser, sessão restaurada após reload e logout verificados

### Tarefas manuais pendentes

- [ ] **Confirmar com o professor** que a stack (Laravel + SQLite, Node + Socket.IO, Vue 3) e o gateway de pagamentos não são substituições que exijam aprovação escrita. Não bloqueia as fases seguintes; fazer antes da entrega.
- [ ] **Primeiro deploy vazio na ESTG** quando o acesso estiver disponível: API, servidor WebSocket e build do frontend, apenas com a rota de saúde. Registar URLs e processo em `docs/deploy.md` (a criar na Fase 15).

## Fase 02 — API: carteira e pagamentos

- [x] Tabelas `settings`, `wallets` e `transactions` com `CHECK (balance >= 0)`
- [x] `SettingsService` com cache e fallback para `config/checkers.php`
- [x] `GET /api/settings/public` sem autenticação
- [x] `GET /api/wallet` e `GET /api/wallet/transactions` com filtros e paginação
- [x] `POST /api/wallet/deposit` e `POST /api/wallet/withdraw` com gateway simulado
- [x] Validação local das cinco referências e do valor inteiro 1–99
- [x] Idempotência por utilizador e reconciliação manual de respostas ambíguas
- [x] Saldo debitado atomicamente antes do gateway; reversão em falhas conhecidas
- [x] Seeders de configurações e carteiras coerentes com o livro-razão
- [x] Testes Pest de serviços, endpoint, depósitos, levantamentos, referências e coerência dos seeders
- [x] Contrato da API, modelo de dados e decisões actualizados

**Verificação externa (25/11/2026):** o gateway simulado respondeu `404` em
`POST /api/payments` e `POST /api/withdraws` (`Cannot POST ...`); a implementação
mantém o contrato do Anexo A e mapeia esse código para `503`, sem creditar o
depósito e revertendo o levantamento. Os testes com `Http::fake` cobrem os fluxos
`201`, `422`, `5xx` e timeout.

## Fase 03 — API: jogos e histórico

- [x] Configurações `ranked_entry_fee`, `rank_k` e `rank_initial` semeadas e expostas em `/api/settings/public`
- [x] Migration nova com `bot_level` e índices em `player1_id`, `player2_id`, `ended_at`
- [x] Enums `GameType`, `GameStatus` e `GameEndReason`, casts, relações, scopes e estados de factory
- [x] Ledger com `game_entry`, `game_prize` e `game_refund` ligados por `game_id`
- [x] Middleware `service.token` com `hash_equals` e `GET /api/internal/auth/verify`
- [x] `POST /api/internal/games` com cobrança atómica da entrada ranked e idempotência por `uuid`
- [x] `POST /api/internal/games/{uuid}/finish` com Elo, prémio/reembolso, estatuto atómico e idempotência
- [x] `POST /api/internal/games/{uuid}/cancel` com reembolso e idempotência
- [x] Hook de bracket de torneio marcado no fecho de jogos `T`
- [x] Rotas Lab 05 de escrita de jogos bloqueadas com `403`
- [x] Histórico pessoal, lista pública, detalhe autorizado, leaderboard e perfil público
- [x] Resources sem emails de outros utilizadores e sem saldo de terceiros
- [x] Testes Pest de middleware, cobrança, Elo, prémios, reembolsos, concorrência, histórico e privacidade
- [x] Seeders com jogos terminados, ranks, prémios e razão coerentes
- [x] Contrato da API, modelo de dados, decisões e referências de skills actualizados

**Verificação:** `php artisan test --compact` com 157 testes; Pint limpo;
`migrate:fresh --seed` e `route:list --path=api` (29 rotas, middleware
confirmado em `-v`) verificados. Smoke HTTP com `SERVICE_TOKEN` temporário:
criação ranked `201`, finish `200`, retry de finish `200`, cancel depois de
`E` `409`, cancel de jogo activo `200` com dois reembolsos e retry `200`.

### Alinhamento com o Lab 06

- [x] Migração Laravel: `photo_url`, códigos de role `A`/`U`, `gamesQuery()` e policy attribute no modelo.
- [x] Controllers de utilizadores separados entre perfil e administração; autorização com `#[Authorize]`.
- [x] Upload de foto, armazenamento em disco public, rotas `users/me`, `files/userphoto` e `users/{user}/photo-url`.
- [x] Frontend com `appSettings`, sessionStorage, perfil, photo_url e menus Lab 06.
- [x] WebSocket com dotenv, `API_BASE_URL`, axios em `api/auth.js` e join com ack opcional. (Substituído na Fase 10: `fetch` nativo, `services/apiClient.js`, `join` com `token`/`guestKey`.)
- [x] Contratos, modelo de dados e referências de skills atualizados.

## Fase 06 — Frontend: base, autenticação e carteira

- [x] Axios numa única instância, interceptores e helpers de erros 422
- [x] Stores de autenticação, settings e carteira
- [x] Rotas, guards, títulos e redirecionamento pós-login
- [x] Layout responsivo, navbar, saldo e menu mobile
- [x] Login, registo, perfil, password e páginas 403/404
- [x] Wallet com previews, validação, confirmação e idempotência
- [x] Histórico paginado com filtros, tabela/cards, estados de loading/empty/error
- [x] Checklist manual em `docs/qa-frontend.md`
- [x] Lint e build do frontend passam

## Fase 07 — Frontend: histórico, leaderboard e torneios

- [x] API store com métodos para histórico, jogos, leaderboard, perfis e torneios
- [x] Stores de jogos, leaderboard e torneios com estados de carregamento/erro e limpeza de estado de utilizador no logout
- [x] Rotas lazy-load públicas e protegidas, guardas existentes preservadas e navbar responsiva actualizada
- [x] Histórico com filtros na URL, paginação, estatísticas do perfil e layout de tabela/cards
- [x] Detalhe de jogo com jogadores, ranks, resultado, movimentos e placeholder de replay
- [x] Leaderboard paginado com realce do utilizador, posição própria e top 3
- [x] Perfil público sem email/saldo e link de edição para o próprio utilizador
- [x] Lista/detalhe de torneios, inscrição/saída confirmadas, saldo actualizado, bracket e página “My tournaments”
- [x] Home com top 5, até 3 torneios abertos e últimos 3 jogos do utilizador
- [x] Componentes comuns, formatters e composable de sincronização URL criados e reutilizados
- [x] QA manual da Fase 7 documentado em `docs/qa-frontend.md`
- [~] Smoke browser parcial: home e lista/detalhe de torneios carregam dados; falta validar fluxos autenticados e restantes páginas
- [~] API não fornece data pública de adesão, marcação de captura, estado interrompido no histórico nem ID numérico de jogo no bracket; limitações registadas em `docs/contrato-api.md`
- [~] Dados/API também podem expor movimento fora da faixa (seed `33-29`), prémios divergentes do esquema e seeds repetidos após saída/reinscrição; o frontend mostra os dados da API sem os alterar
- [ ] Verificar manualmente todos os fluxos de saldo, estados de torneio/bracket e viewports conforme a checklist de QA

## Fase 08 — Frontend: administração

- [x] Rotas lazy-loaded protegidas por autenticação/papel, layout responsivo e navegação condicional.
- [x] Dashboard com intervalo na URL, métricas agregadas, classificação, jogos por tipo e torneios por estado.
- [x] Gestão de utilizadores com pesquisa, filtros, ordenação, paginação, criação, detalhe, bloqueio, alteração de papel, nota, eliminação lógica e restauro.
- [x] Gestão de torneios com criação/edição, esquema de prémios, início apenas com lotação completa e cancelamento confirmado.
- [x] Definições com validação, confirmação, descarte e atualização das definições públicas após guardar.
- [x] Livro-razão com filtros, totais, exportação CSV autenticada, detalhe de transação e reconciliação.
- [x] Registo de auditoria paginado e apenas de leitura; estado administrativo limpo no logout.
- [~] QA manual no browser e nos fluxos de administrador/jogador pendente.
- [~] Séries diárias, exportação CSV filtrada, papel na criação e logs de torneios dependem de gaps da API.
- [~] Inconsistência entre validação e pagamento das percentagens de prémios; registada em `docs/qa-frontend.md`.

## Fase 09 — Regras hardcoded do jogo

Correção aplicada: as regras deixaram de ser um pacote partilhado e passaram
para o estado do servidor WebSocket, em estilo Lab 05.

- [x] Regras em `websockets/state/game.js`; tabuleiro e procura de jogadas em `websockets/state/checkers.js`
- [x] Game object mutável com `createGame`, `joinGame` e `getGames`
- [x] Tabuleiro 1-32, coordenadas, posição inicial e 7 jogadas iniciais
- [x] Movimentos de peão e dama, captura obrigatória e capturas múltiplas
- [x] Máximo de peças e depois máximo de damas; códigos `capture_mandatory` e `maximum_capture_required`
- [x] Promoção, vitória por captura/bloqueio e estados terminais
- [x] Repetição tripla, regra das 20 jogadas e regra das 12 jogadas simplificada
- [x] `createBoard`, `getLegalMoves`, `playMove` e `canOfferDraw`
- [x] Testes `node:test`: 46 testes das regras em `websockets/state/game.test.js`, mais o teste de conexão
- [x] `docs/regras-do-jogo.md` actualizado e pacote `packages/` removido
- [x] Skills actualizadas para as regras hardcoded
- [x] Integração com os eventos do servidor WebSocket (Fase 10)

## Fase 10 — WebSockets: jogo casual

- [x] Identidade resolvida no servidor: Sanctum via API interna; bloqueados recusados; convidados com `guestKey` gerada pelo servidor e guardada em `sessionStorage`
- [x] Várias ligações da mesma identidade (separadores) e reconexão com período de graça configurável
- [x] Lobby público de jogos em espera (`get-games`, `create-game`, `cancel-game`, `join-game`)
- [x] Jogo casual com cores, turnos, tabuleiro e relógio autoritativos no servidor
- [x] Eventos `make-move`, `resign`, `offer-draw`, `accept-draw`, `decline-draw` e `rejoin-game`
- [x] Snapshot `game-change` com `legalMoves` apenas para quem joga; `game-over` com cor vencedora e motivo
- [x] Relógio por jogador, timeout, abandono, empates (acordo, repetição, 20 jogadas, 12 jogadas) e retenção temporária do resultado
- [x] Persistência best-effort de jogos com pelo menos um jogador registado; jogos entre convidados não são gravados
- [x] Frontend: rota de lobby, página de jogo ao vivo, tabuleiro interactivo, relógios, desistência e propostas de empate
- [x] Testes de integração Socket.IO com API simulada: 60 testes `node:test` no total
- [x] `docs/contrato-eventos.md` actualizado com eventos, snapshot, erros, relógio e persistência
- [ ] QA manual no browser dos fluxos casual, reconexão e dois separadores

## Fases seguintes

**Estado parcial pós-migração**

- [x] Fase 10 — WebSockets: jogo casual (implementação concluída; QA manual pendente)

- [x] Fase 01 — API: autenticação e utilizadores
- [x] Fase 02 — API: carteira e pagamentos
- [x] Fase 03 — API: jogos e histórico
- [x] Fase 04 — API: torneios (listagem, inscrição, bracket, prémios, cancelamento, seeders e testes concluídos)
- [~] Fase 05 — API: administração (implementação core feita: admin users/settings/logs/stats/ledger básicos; faltam testes Phase 5 completos, seeders finais e atualização completa de docs/contrato/modelo/decisões)
- [x] Fase 06 — Frontend: base, autenticação e carteira
- [~] Fase 07 — Frontend: histórico, ranking e torneios (implementação feita; limitações da API e QA manual pendentes)
- [~] Fase 08 — Frontend: painel de administração (implementação feita; gaps da API e QA manual pendentes)
- [x] Fase 09 — Regras hardcoded das Damas portuguesas
- [x] Fase 10 — WebSockets: jogo casual
- [ ] Fase 11 — WebSockets: ranked e integração com a API
- [ ] Fase 12 — Espectadores
- [ ] Fase 13 — Jogo contra bot
- [ ] Fase 14 — Torneios em tempo real
- [ ] Fase 15 — Fecho: dados, deploy, relatório e apresentação

## Localização global pt-PT / Coins

- [x] Glossário pt-PT criado em `docs/glossario.md`; regras de idioma e moeda alinhadas nas instruções e skills.
- [x] API configurada com locale `pt_PT`, ficheiros de tradução, mensagens de validação/erro e moeda `Coins`.
- [x] Migrações atualizam a moeda e os dados de demonstração existentes sem recriar a base de dados.
- [x] Seeders e fábricas usam nomes e conteúdo de demonstração em pt-PT.
- [x] Frontend e WebSocket apresentam texto visível em pt-PT; identificadores e contratos técnicos permanecem inalterados.
- [x] README documenta o arranque com `composer run dev` e `npm run dev` nos outros serviços.
- [x] Testes da API (171), lint e testes do WebSocket; ESLint sem correção automática, Oxlint e build do frontend.
- [~] QA no browser: home e torneios públicos verificados; falta percorrer autenticação, carteira, histórico, ranking, fluxos de torneio e layouts móveis.

### Fase 11 â€” Jogos competitivos
- Estado: implementada (base)
- Data: 2026-12-14
- Notas:
  - Matchmaking ranked no WebSocket (anked-queue/anked-cancel) com janela de rank progressiva e validaÃ§Ã£o de token/saldo/bloqueio na API.
  - InÃ­cio ranked sÃ³ apÃ³s POST /api/internal/games confirmado; journal durÃ¡vel antes do create; cores aleatÃ³rias; is_public:true.
  - LiquidaÃ§Ã£o durÃ¡vel com outbox.json + worker de retry; game-over com settlement:pending; game-settled/wallet-updated apÃ³s confirmaÃ§Ã£o API.
  - RecuperaÃ§Ã£o de crash: journal reencaminha para cancel server_restart; outbox reprocessado.
  - Frontend: pÃ¡gina /games/ranked (auth), navbar â€œCompetitivoâ€, badges de entrada/prÃ©mio/liquidaÃ§Ã£o, handlers de fila/settlement.
  - Testes WS: matchmaking unitÃ¡rio + integraÃ§Ã£o ranked (queue/start/422/ambÃ­guo/finish settlement). Suite completa passa excepto 	est/connection.test.js isolado que depende da API real devolver 401 (ambiente sem API).
- DecisÃµes: D-81 a D-91
- PendÃªncias:
  - Gap API: abandono bilateral sem vencedor nÃ£o Ã© representÃ¡vel (workaround draw_agreed no finish ranked).
  - Gap documental: docs/contrato-api.md nÃ£o lista anked_entry_fee no exemplo de settings pÃºblicas (API jÃ¡ expÃµe).
  - QA manual browser completa (dois browsers) e reconciliaÃ§Ã£o admin/ledger nÃ£o executadas neste ambiente.


### Fase 12 — Espectadores
- Estado: implementada (base)
- Data: 2026-03-17
- Notas:
  - Backend: estado de espectadores em memória (por identidade+socket), sala `game-<id>-spectators`, eventos `get-live-games/stop-live-games/watch-game/unwatch-game`, `live-games` e `spectators-update` com throttle (<=1/s).
  - Jogos casuais aceitam `isPublic` na criação (default true); privados não listados/assistíveis (`game_not_found`). Ranked sempre público.
  - Snapshot espectador: sem `legalMoves`, sem `settlementInfo` pessoal/saldos; inclui `you.role='spectator'`, `spectators`, estado público.
  - Frontend: `/games/live`, `/games/:id/watch`, link "Ao vivo" na navbar, toggle "Jogo público" no lobby, card "Jogos ao vivo" no lobby, contador de espectadores na página do jogador.
  - Limites: `MAX_SPECTATORS_PER_GAME=100`, `MAX_WATCHING_PER_IDENTITY=3`.
  - Testes WS existentes passam (69/70; 1 falha conhecida de ambiente em connection.test.js). Lint WS ok. Lint/build frontend ok.
  - QA manual browser pendente (3 browsers/guest).
