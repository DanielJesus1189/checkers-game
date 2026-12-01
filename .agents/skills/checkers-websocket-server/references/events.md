# Eventos Socket.IO

## Cliente → servidor

- `join { token }`
- `leave`
- `get-games`
- `create-game`
- `join-game { gameId }`
- `leave-game { gameId }`
- `move { gameId, path }`
- `resign { gameId }`
- `offer-draw { gameId }`
- `accept-draw { gameId }`
- `decline-draw { gameId }`
- `spectate-game { gameId }`
- `rejoin-game { gameId }`

## Servidor → cliente

- `join-confirmed { id, name, nickname, rank }`
- `auth-error { code, message }`
- `games { games }`
- `game-change { game }`
- `game-error { code, message }`
- `draw-offered { gameId, by }`
- `game-over { gameId, winner, reason, rankChange?, prize? }`

## Integração com a API (Fase 3)

Os eventos acima mantêm-se; o servidor WebSocket passa a usar o contrato
interno da API para autenticar e persistir jogos:

- `join { token }` valida o token com `GET /api/internal/auth/verify`,
  enviando `X-Service-Token` e `Authorization: Bearer <token>`;
- criação de jogo chama `POST /api/internal/games` com `X-Service-Token` e um
  `uuid` gerado no servidor;
- fecho chama `POST /api/internal/games/{uuid}/finish` e propaga
  `settlement` (ranks, prémio ou reembolsos e saldos) em `game-over`;
- cancelamento/abandono chama `POST /api/internal/games/{uuid}/cancel`;
- `finish` e `cancel` são idempotentes: retries devem usar o mesmo `uuid` e
  podem voltar a emitir o último estado sem repetir efeitos económicos.

Usar nomes kebab-case e actualizar `docs/contrato-eventos.md` em simultâneo
quando estes eventos mudarem. Os payloads internos estão em
`docs/contrato-api.md`.
