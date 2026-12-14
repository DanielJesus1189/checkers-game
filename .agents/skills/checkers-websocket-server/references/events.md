# Eventos Socket.IO

Contrato detalhado em `docs/contrato-eventos.md`. Usar kebab-case e actualizar
os dois ficheiros em simultâneo quando os eventos mudarem.

## Cliente → servidor

- `join { token?, guestKey? }`
- `leave`
- `get-games`
- `create-game { color?, clockSeconds? }`
- `cancel-game { gameId }`
- `join-game { gameId }`
- `rejoin-game { gameId }`
- `make-move { gameId, path }`
- `resign { gameId }`
- `offer-draw { gameId }`
- `accept-draw { gameId }`
- `decline-draw { gameId }`

Fases futuras (ainda não implementadas): `spectate-game`, fila ranked, bot e
torneios.

## Servidor → cliente

- `joined { id, nickname, rank, isGuest, guestKey, activeGameId }`
- `auth-error { code, message }`
- `games { games, activeGameId }`
- `game-change { game }`
- `game-error { code, message }`
- `draw-offered { gameId, color }`
- `draw-declined { gameId }`
- `player-disconnected { gameId, color, graceSeconds }`
- `player-reconnected { gameId, color }`
- `game-over { gameId, winner, reason }`

`winner` é a cor (`white`/`black`) ou `null`; a API traduz para `winner_id`.

## Identidade

- Com token, validar em `GET /api/internal/auth/verify` com `X-Service-Token` e
  `Authorization: Bearer <token>`; nunca confiar em dados do cliente.
- Sem token, o servidor gera uma `guestKey` e devolve-a em `joined`.
- Token inválido ou conta bloqueada devolve `auth-error`; não há fallback para
  convidado.

## Estado do jogo

As regras estão hardcoded em `websockets/state/game.js`; não há pacote nem
motor separado. `game-change` envia `board`, `turn`, `clocks`, `moveNumber`,
`lastMove`, `history`, `draw`, `result`, `players`, `you.color` e, só para quem
está a jogar, `legalMoves`. O cliente filtra esses `path` por prefixo e não
calcula regras.

## Persistência (Fase 10)

Só jogos casuais com pelo menos um jogador registado são persistidos, de forma
best-effort: `POST /api/internal/games` no arranque e
`POST /api/internal/games/{uuid}/finish` no fim. Uma falha da API nunca bloqueia
a partida. Ver os gaps conhecidos em `docs/contrato-api.md`.


## Fase 12
Ver `docs/contrato-eventos.md` secção Fase 12 (eventos/payloads/erros de espectadores).
