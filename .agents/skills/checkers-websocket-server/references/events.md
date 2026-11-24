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

Usar nomes kebab-case e actualizar `docs/contrato-eventos.md` em simultâneo.
