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

Concluída:

- POST `/api/register`, login e logout com tokens Sanctum e limites de pedidos
- Perfil e recursos de utilizador com autorização por papel e propriedade
- Bloqueio de contas e revogação de tokens
- Alteração segura da password e expiração configurável dos tokens
- Enum de papel, avatar, factories e seeders de demonstração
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

Implementar e testar uma única regraset hardcoded no servidor WebSocket; não
criar um pacote de motor partilhado nem suporte para regrasets configuráveis.

## Fase 10 - WebSockets - jogo casual

Reutilizar `server.js`, `events/`, `state/`, o lobby Lab 05, os eventos
kebab-case e `game-change`.
Os handlers de jogo são stubs e devem ser ligados ao motor nesta fase.

## Fase 11 - Ranked

Validar/ cobrar via API e fechar idempotentemente.

## Fases 12-15

12 espectadores; 13 bot; 14 torneios em tempo real; 15 fecho, deploy,
dados, relatório e apresentação.
