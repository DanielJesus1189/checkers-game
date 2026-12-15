---
name: checkers-websocket-server
description: "Servidor Node >=22.18 + Socket.IO 4.8 em websockets/: estrutura server.js, events/, state/, services/, eventos kebab-case, autenticação Sanctum, autoridade do jogo, lobby casual, relógio, reconexão, ranked, espectadores, bot e torneios."
---

# Servidor WebSocket

## Estrutura

```text
websockets/index.js            arranque, settings refresh, shutdown
websockets/server.js           Server, CORS, opções, handlers, stop
websockets/events/connection.js join/leave/disconnect e identidade
websockets/events/game.js      lobby, jogo, empates, relógio, reconexão
websockets/state/connection.js sessões e identidades multi-separador
websockets/state/game.js       regras hardcoded + game object mutável
websockets/state/checkers.js   funções puras de tabuleiro
websockets/services/           config, API, settings, vista, persistência, rate limit
websockets/test/               testes de integração Socket.IO
```

- `index.js` não usa `dotenv`; os scripts `dev`/`start` passam
  `--env-file-if-exists=.env`.
- `server.js` aceita `port` e opções (`corsOrigin`, `reconnectGraceSeconds`,
  `gameClockSeconds`, `drawPolicy`, `resultRetentionMs`, ...), limita
  `maxHttpBufferSize` a 10 kB e expõe `serverStart`/`serverStop`.
- `events/` contém apenas listeners Socket.IO; `state/` não importa o servidor.
  O timeout do relógio chama o anfitrião via `setTimeoutHandler`.
- Não criar importações circulares entre `events/` e `state/`.

## Identidade

- Com token, validar com `GET /api/internal/auth/verify` (Bearer Sanctum). Nunca
  confiar em `userId`/`nickname` enviados pelo cliente.
- Sem token, entrar como convidado com `guestKey` gerada pelo servidor
  (`randomUUID` sem hífenes) e devolvida em `joined`; o cliente guarda-a em
  `sessionStorage` e reenvia-a para retomar o lugar.
- Token inválido **não** faz fallback para convidado; devolver `auth-error`
  (`invalid_token`/`blocked`).
- Chaves internas `u:<id>` e `g:<guestKey>`. Vários sockets podem partilhar a
  identidade; só a saída do último dispara a desconexão do jogador.
- CORS usa `CORS_ORIGIN`; nunca `*` por omissão. Rank, saldo e prémios ficam na
  API.

## Eventos (kebab-case)

Cliente → servidor: `join`, `leave`, `get-games`, `create-game`, `cancel-game`,
`join-game`, `rejoin-game`, `make-move`, `resign`, `offer-draw`, `accept-draw`,
`decline-draw`.

Servidor → cliente: `joined`, `auth-error`, `games`, `game-change`, `game-error`,
`draw-offered`, `draw-declined`, `player-disconnected`, `player-reconnected`,
`game-over`.

Contrato completo e forma do snapshot em `docs/contrato-eventos.md`; manter
sincronizado em qualquer alteração.

## Jogo casual (Fase 10)

- `game.id` é UUID; a sala é `game-<id>`. `createGame` cria em `waiting`;
  `joinGame` assenta as cores, inicia o relógio e passa a `playing`.
- `playMove(game, path)` valida o caminho completo. Erros estáveis:
  `game_over`, `invalid_path`, `illegal_move`, `capture_mandatory`,
  `maximum_capture_required`. Responder com `game-error` em pt-PT.
- `legalMoves` só é incluído no snapshot de quem está a jogar.
- Relógio autoritativo: só o lado do turno desconta, com `performance.now`; um
  temporizador unref por jogo. Timeout termina com `timeout` e vencedor
  adversário.
- Período de graça configurável: `player-disconnected`, `player-reconnected`;
  ao expirar, `abandoned` (empate se ambos estiverem desligados).
- Fim de jogo: `captured`, `blocked`, `resigned`, `timeout`, `abandoned`,
  `draw_agreed`, `draw_repetition`, `draw_20_moves`, `draw_12_move_rule`.
- Empate por acordo: `canOfferDraw` + política do servidor. Predefinição `fpd`
  (≤8 peças e damas dos dois lados); `free` remove a restrição. Uma proposta
  pendente e um cooldown por cor.
- Resultado retido em memória `RESULT_RETENTION_MS` (5 min por omissão).
- Persistência best-effort só com pelo menos um jogador registado. Chamar
  `POST /api/internal/games` e `/finish` com retries; nunca bloquear a partida.
  Não é possível gravar vencedor convidado contra registado nem fim sem
  vencedor fora dos motivos de empate — registar aviso e continuar.

## Testes

- `npm test` usa `node:test`. Testes de integração arrancam `serverStart(0, ...)`,
  ligam clientes `socket.io-client`, usam convidados e uma API `fetch` simulada.
- Limpar estado entre testes: `resetGames`, `clearSessions`, `resetRateLimits`,
  `resetPersistence`, `shutdownGameState`.
- `npm run lint` antes de fechar a fase.

## Fase 14 — torneios em tempo real

- O coordenador está atrás de `TOURNAMENTS_REALTIME_ENABLED=false` por omissão.
- Consome `tournament-events` por cursor e faz polling de reconciliação dos
  torneios `in_progress`; não confia em dados de identidade vindos do cliente.
- Apenas participantes registados confirmam presença. O prazo é
  `MATCH_CHECKIN_SECONDS`; múltiplos sockets da mesma identidade contam uma vez.
- O WS cria um jogo público `T`, associa-o à partida via API e só depois inicia
  o relógio. A API continua a autoridade de dinheiro, rank e bracket.
- Finish e walkover usam journal/outbox duráveis. Só se emitem resultados
  pessoais quando a API confirma settlement; falhas definitivas não anunciam
  falsamente um avanço.
- Jogos de torneio não permitem proposta de empate; empate e desforra seguem a
  resposta API. Testar o contrato de settlement, restart e retry.


## Fase 12 (espectadores)
- Sala de jogadores: `game-<id>`; sala de espectadores: `game-<id>-spectators`.
- Eventos: `get-live-games/stop-live-games/watch-game/unwatch-game`, broadcasts `live-games` e `spectators-update` (throttle 1/s).
- Snapshot espectador: `you.role='spectator'`, sem `legalMoves`, sem `settlementInfo` pessoal, sem draw-offered/wallet/settled privados.
- `isPublic` no jogo (casual default true, criador pode false; ranked sempre true). Privado => `game_not_found`.
- Fase 13: jogos bot são casuais públicos (não persistir rank). Fase 14: jogos de torneio são sempre públicos e reutilizam live list/watch.
