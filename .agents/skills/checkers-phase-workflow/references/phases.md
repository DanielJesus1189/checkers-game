# Fases

## Fase 00 - Fundações e decisões

Concluída na base Lab 05:

- [x] Decisões e moeda
- [x] Modelo e contratos
- [x] Laravel Lab 05
- [x] Vue Lab 05
- [x] WebSocket Lab 05
- [x] Motor partilhado
- [ ] Confirmar tecnologia com o professor
- [ ] Primeiro deploy vazio na ESTG

## Fase 01 - API - Autenticação e utilizadores

Já existe na base/migração:

- POST `/api/login`
- POST `/api/logout`
- GET `/api/users/me`
- `User::HasApiTokens`
- Sanctum, migrations, factories e testes
- `role`, `blocked`, `nickname`, `rank`, soft deletes

Resta implementar:

- POST `/api/register`
- logout/revogação definitiva já adaptada
- perfil público e privado completos
- edição de password
- middleware/policies por papel
- utilizadores bloqueados não autenticam
- seeder admin já definido

## Fase 02 - Carteira

Começa a partir da estrutura de API existente; implementar wallet,
transactions, gateway e serviços.

## Fase 03 - Jogos e histórico

Já existe:

- tabela `games` Lab 05 convertida para Checkers
- `player1_id`, `player2_id`, `winner_id`
- enums `C/R/B/T` e `PE/PL/E/I`
- `uuid`, rank snapshots, `entry_fee`, `prize`, `moves`,
  `is_public`, `tournament_match_id`
- resources, requests e factories
- leitura autenticada mínima de `/api/games`

Resta implementar:

- criação/finalização/cancelamento internos
- cobrança ranked
- rank/prémio em transação
- idempotência
- histórico e leaderboard

## Fase 04 - Torneios

Tabelas de torneio ainda por criar.

## Fase 05 - Administração

Roles já preparados no modelo; resta gestão completa, settings,
estatísticas e ledger.

## Fase 06 - Frontend base, auth e carteira

O layout Lab 05, stores e login já existem. O resto começa nesta fase.

## Fase 07 - Histórico, ranking e torneios

Páginas novas em `src/pages/`.

## Fase 08 - Administração

Painel por role.

## Fase 09 - Motor de regras

Implementar `packages/checkers-engine/` e testes `node:test`.

## Fase 10 - WebSockets - jogo casual

Reutilizar `server.js`, `events/`, `state/`, o lobby Lab 05, os eventos
kebab-case e `game-change`.
Os handlers de jogo são stubs e devem ser ligados ao motor nesta fase.

## Fase 11 - Ranked

Validar/ cobrar via API e fechar idempotentemente.

## Fases 12-15

12 espectadores; 13 bot; 14 torneios em tempo real; 15 fecho, deploy,
dados, relatório e apresentação.
