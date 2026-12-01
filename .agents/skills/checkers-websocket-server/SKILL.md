---
name: checkers-websocket-server
description: "Servidor Node >=22.18 + Socket.IO 4.8 em websockets/: estrutura server.js, events/, state/, eventos kebab-case, autenticação Sanctum, autoridade do jogo, lobby, reconexão, ranked, espectadores, bot e torneios."
---

# Servidor WebSocket

## Base Lab 05

Usar a convenção herdada:

```text
websockets/index.js
websockets/server.js
websockets/events/connection.js
websockets/events/game.js
websockets/state/connection.js
websockets/state/game.js
websockets/api.js
```

- `index.js`: variável `PORT`, arranque e logging.
- `server.js`: cria o `Server`, CORS sem wildcard em produção e regista handlers.
- `events/`: listeners Socket.IO.
- `state/`: Mapas/estado em memória apenas.
- Não circular imports. Injectar callbacks/emitter ou um módulo notificador pequeno.
- Eventos em kebab-case: `join`, `leave`, `get-games`, `create-game`,
  `join-game`, `games`, `game-change`, `move`, `resign`, `offer-draw`,
  `accept-draw`, `decline-draw`, `spectate-game`, `rejoin-game`.
- O servidor começa com handlers finos até à Fase 10; não portar lógica do jogo da memória.

## Segurança

- Validar o token Sanctum chamando `GET /api/users/me` com o Bearer token.
- Nunca confiar no objecto `user` nem em `userId` enviado pelo cliente.
- Tirar a identidade do servidor e associar ao socket ID.
- Rejeitar conta bloqueada com `auth-error` (e em fases de jogo, se a API indicar utilizador bloqueado via verify interno/admin, desligar/rejeitar conforme contrato).
- CORS usa `CORS_ORIGIN` do `.env`; nunca `*` por omissão.
- Rank, saldo e prémios são processados pela API.

## Regras do jogo

Implementar uma única regraset hardcoded de Damas portuguesas neste servidor.
Não criar um pacote de motor partilhado nem suporte para várias regrasets.
