# Contrato de eventos Socket.IO

Versão: Fase 14 (jogo em tempo real e torneios). Servidor local: `http://localhost:3001`.
Os nomes são kebab-case. O servidor é a autoridade do jogo e não confia em
identidades, tabuleiros ou resultados enviados pelo cliente.

## Convenções

- Casas usam 1-32. Um movimento é um caminho `path: [origem, ...aterragens]`.
- O cliente envia apenas a intenção da jogada; validação, captura obrigatória,
  promoção e fim de jogo são calculados em `websockets/state/game.js`.
- O estado oficial chega sempre por `game-change`.
- `game.id` é um UUID gerado com `crypto.randomUUID()`. As salas Socket.IO são
  `game-<id>`.

## Ligação

O frontend cria o Socket.IO com:

```js
{
  auth: {
    token: sessionStorage.getItem('token') || null,
    guestKey: sessionStorage.getItem('checkers.guestKey') || null,
  }
}
```

`join` aceita `{ token?, guestKey? }` e é executado uma vez por ligação:

| Situação | Resultado |
|---|---|
| `token` válido | identidade registada resolvida em `GET /api/internal/auth/verify` |
| `token` inválido (API responde 401) | `auth-error` com `invalid_token`; não há fallback para convidado |
| utilizador bloqueado (API responde 403) | `auth-error` com `blocked` |
| API indisponível, timeout ou erro 5xx | `auth-error` com `internal_error`; não há fallback para convidado |
| sem `token` | convidado com `guestKey` gerada pelo servidor ou reaproveitada |
| `guestKey` inválida/ausente | o servidor gera uma nova chave de 32 caracteres |

A `guestKey` é devolvida em `joined` e deve ser guardada em `sessionStorage`.
Enviá-la novamente na mesma sessão do browser retoma o mesmo lugar e o mesmo
jogo. Várias ligações (separadores) podem partilhar a mesma identidade; só a
saída da última ligação marca o jogador como ausente.

## Cliente → servidor

| Evento | Payload | Resposta |
|---|---|---|
| `join` | `{ token?, guestKey? }` | `joined` ou `auth-error` |
| `leave` | — | remove a sessão; aplica o período de graça |
| `get-games` | — | `games` |
| `create-game` | `{ color?: 'white'\|'black'\|'random', clockSeconds?: 60-3600 }` | `game-change` da sala e `games` |
| `cancel-game` | `{ gameId }` | remove o jogo em espera e actualiza `games` |
| `join-game` | `{ gameId }` | `game-change` para os dois jogadores e `games` |
| `rejoin-game` | `{ gameId }` | snapshot `game-change` do jogador |
| `make-move` | `{ gameId, path: number[] }` | `game-change` (ou `game-over`) |
| `resign` | `{ gameId }` | `game-over` |
| `offer-draw` | `{ gameId }` | `draw-offered` ao adversário e `game-change` |
| `accept-draw` | `{ gameId }` | `game-over` com `draw_agreed` |
| `decline-draw` | `{ gameId }` | `draw-declined` ao proponente e `game-change` |

`clockSeconds` é opcional; quando omitido usa `game_clock_seconds` das
definições públicas. A cor `random` é resolvida no servidor.

## Servidor → cliente

| Evento | Payload |
|---|---|
| `joined` | `{ id, nickname, rank, isGuest, guestKey, activeGameId }` |
| `auth-error` | `{ code, message }` |
| `games` | `{ games: LobbyGame[], activeGameId }` |
| `game-change` | `{ game: GameSnapshot }` |
| `game-error` | `{ code, message }` |
| `draw-offered` | `{ gameId, color }` |
| `draw-declined` | `{ gameId }` |
| `player-disconnected` | `{ gameId, color, graceSeconds }` |
| `player-reconnected` | `{ gameId, color }` |
| `game-over` | `{ gameId, winner: 'white'\|'black'\|null, reason }` |

`winner` é a cor vencedora, não um id de utilizador. A persistência na API
traduz a cor para `winner_id` quando possível.

### `GameSnapshot`

```json
{
  "id": "8f1d...",
  "status": "waiting | playing | ended",
  "players": {
    "white": { "nickname": "Ana", "rank": 1200, "isGuest": false, "connected": true },
    "black": { "nickname": "Convidado-1A2B", "rank": null, "isGuest": true, "connected": true }
  },
  "board": [{ "color": "white", "king": false }, null],
  "turn": "white",
  "clocks": { "whiteMs": 599000, "blackMs": 600000, "serverNow": 1765000000000 },
  "moveNumber": 0,
  "lastMove": { "path": [9, 13], "captured": [] },
  "moves": [[9, 13]],
  "history": [{ "color": "white", "path": [9, 13], "captured": [], "promotes": false }],
  "draw": { "offeredBy": null, "canOffer": false },
  "result": null,
  "you": { "color": "white" },
  "legalMoves": [[9, 13], [9, 14]]
}
```

- `board` tem 32 posições, índice `square - 1`; cada célula é `null` ou
  `{ color, king }`.
- `legalMoves` só é incluído no snapshot do jogador cujo turno está a decorrer.
  O adversário nunca recebe os caminhos legais.
- `clocks.serverNow` é o instante do servidor em milissegundos. O cliente usa
  `serverNow` e `turn` para animar o relógio; o valor oficial é sempre o do
  servidor.
- `result` é `null` enquanto o jogo não termina. No fim:
  `{ "winner": "white" | "black" | null, "reason": "captured" | ... }`.
- `status: "waiting"` existe só enquanto um jogo criado espera adversário.

### `LobbyGame`

```json
{
  "id": "8f1d...",
  "creator": { "nickname": "Ana", "rank": 1200, "isGuest": false },
  "color": "white",
  "clockSeconds": 600,
  "createdAt": "2026-12-12T10:00:00.000Z",
  "own": true
}
```

`color` é a cor escolhida pelo criador; quem entra fica com a cor oposta.
`activeGameId` identifica o jogo em espera ou a decorrer da identidade que
recebe o evento, ou `null`.

## Relógio

- Cada jogador tem o mesmo tempo inicial; só o relógio de quem está a jogar
  diminui.
- O servidor agenda um único temporizador por jogo. Ao esgotar, termina com
  `winner` = adversário e `reason: "timeout"`.
- O tempo é descontado no servidor com relógio monotónico; `serverNow` serve
  apenas para a animação no cliente.
- O relógio começa quando o segundo jogador entra em `join-game`.

## Fim de jogo

Motivos possíveis:

`captured`, `blocked`, `resigned`, `timeout`, `abandoned`, `draw_agreed`,
`draw_repetition`, `draw_20_moves`, `draw_12_move_rule`.

- `abandoned` acontece quando o período de graça expira. Se ambos estiverem
  desligados, o resultado é empate (`winner: null`).
- Um jogo termina com `game-change` final e depois `game-over`.
- O resultado fica 5 minutos em memória (`RESULT_RETENTION_MS`) para permitir
  reconexões tardias, e depois é removido.

## Empates

- É obrigatório pelo menos uma jogada de cada lado antes de propor empate.
- Por predefinição a política é `fpd`: só é possível propor empate com no
  máximo 8 peças no tabuleiro e pelo menos uma dama de cada lado
  (`DRAW_AGREEMENT_POLICY=fpd`). `free` remove esta restrição.
- Só pode existir uma proposta pendente. Há um intervalo mínimo entre propostas
  do mesmo jogador (`DRAW_OFFER_COOLDOWN_MS`).
- Uma jogada anula a proposta pendente.

## Erros (`game-error`)

| Código | Significado |
|---|---|
| `invalid_payload` | payload ausente ou fora do formato |
| `game_not_found` | id inexistente ou já removido |
| `game_not_started` | o jogo ainda espera adversário |
| `game_not_available` | jogo já começou ou já não aceita entradas |
| `game_over` | jogo terminado |
| `not_a_player` | a identidade não participa no jogo |
| `not_your_turn` | jogada fora do turno |
| `not_joined` | `join` ainda não foi feito |
| `already_in_game` | a identidade já tem um jogo activo |
| `own_game` | tentativa de entrar no próprio jogo |
| `invalid_path` | caminho com casas inválidas |
| `illegal_move` | jogada não legal |
| `capture_mandatory` | existe captura obrigatória |
| `maximum_capture_required` | a sequência não completa a captura máxima |
| `draw_not_allowed` | política/estado não permite propor empate |
| `draw_offer_pending` | já existe proposta pendente |
| `rate_limited` | excesso de pedidos |
| `internal_error` | falha inesperada no servidor |

As mensagens são em pt-PT e podem ser apresentadas directamente ao utilizador.

## Persistência na API

- Jogos casuais são públicos. O jogo só é gravado quando pelo menos um dos
  jogadores é registado (jogos entre dois convidados não são persistidos).
- A gravação é best-effort: `POST /api/internal/games` e
  `POST /api/internal/games/{uuid}/finish` são tentados com retries; uma falha
  nunca bloqueia a partida.
- Gaps conhecidos da API: não é possível gravar um vencedor convidado contra um
  jogador registado, nem um fim sem vencedor com motivo diferente de empate
  (por exemplo, abandono dos dois lados). Esses fins são ignorados com aviso no
  log; ver `docs/contrato-api.md`.

## Segurança

- Nunca aceitar `userId`, tabuleiro, resultado ou cor vindos do cliente.
- O token é validado no servidor por HTTP contra a API.
- Utilizadores bloqueados recebem `auth-error` com `blocked`; um `401` da API
  recebe `invalid_token`. Falhas de rede ou erros da API recebem
  `internal_error` e nunca são apresentados como sessão expirada.
- A rota de socket não altera dinheiro nem rank; isso continua a ser exclusivo
  da API, em transacções atómicas e idempotentes.
- Não criar importações circulares entre `events/` e `state/`; o estado não
  importa o servidor. Os temporizadores chamam o anfitrião através de
  `setTimeoutHandler`.

## Regras do jogo

As regras estão hardcoded em `websockets/state/game.js`, com o auxiliar puro
`websockets/state/checkers.js`. Não há pacote partilhado nem motor separado. O
cliente filtra os `path` recebidos em `legalMoves` por prefixo para realçar
destinos e guiar capturas múltiplas, sem calcular regras.

## Fase 11 — jogos competitivos (ranked)

Eventos cliente->servidor: `ranked-queue {}` e `ranked-cancel {}`.
Eventos servidor->cliente: `queue-joined { entryFee, rank, windowSize }`,
`queue-update`, `queue-left`, `match-found { gameId }`, `game-over`,
`game-settled` e `wallet-updated { balance }`.

O jogo só começa depois de a API confirmar a cobrança em
`POST /api/internal/games`. O saldo actualizado chega na resposta da API e só
então é emitido como `wallet-updated`. No fim, `game-over` pode indicar
`settlement: 'pending'`; `game-settled` e o saldo final só são enviados depois
de a API confirmar o finish.

Os finishes e cancelamentos usam outbox durável com retry. O journal só é
removido depois do registo durável no outbox. Após reinício, jogos ranked
interrompidos são encaminhados para cancelamento idempotente; falhas definitivas
de finish ficam em dead-letter e exigem revisão, sem settlement anunciado.

Erros ranked: `ranked_disabled`, `ranked_requires_login`, `already_queued`,
`already_in_game`, `ranked_insufficient_balance`, `ranked_unavailable`,
`blocked`, `not_joined` e `rate_limited`.

## Fase 12 — Espectadores

### Novos eventos cliente -> servidor

| Evento | Payload | Resposta |
|---|---|---|
| `get-live-games` | — | `live-games` e subscreve atualizações |
| `stop-live-games` | — | remove subscrição de atualizações |
| `watch-game` | `{ gameId }` | `game-change` (snapshot espectador) + `spectators-update` |
| `unwatch-game` | `{ gameId }` | remove o socket da sala de espectadores |

### Novos eventos servidor -> cliente

| Evento | Payload |
|---|---|
| `live-games` | `{ games: LiveGame[] }` |
| `spectators-update` | `{ gameId, count }` |

`LiveGame`: `{ id, type: 'casual'|'ranked', players:{white,black} (nickname, rank, isGuest), moveNumber, spectators, startedAt, clockSeconds, entryFee, prize }`.
Ordenação: mais espectadores desc, depois início mais recente.

### Diferenças de snapshot

- `viewer: 'player' | 'spectator'` em `you.role`; `you.color` é `null` para espectadores.
- `spectators`: contagem de identidades a assistir.
- Espectadores **nunca** recebem `legalMoves`.
- Espectadores **nunca** recebem `settlementInfo` pessoal/saldos; recebem apenas estado público (resultado, tipo, entrada, prémio).
- `draw.canOffer` é sempre `false` para espectadores.

### Salas

- `game-<id>`: jogadores (recebe snapshots pessoais, `draw-offered`, `draw-declined`, `game-settled`, `wallet-updated`).
- `game-<id>-spectators`: espectadores (recebe snapshot público, `game-over`, `player-disconnected`, `player-reconnected`, `spectators-update`).
- `spectators-update` é emitido para ambas as salas.

### Regras

- Jogos ranked são sempre públicos. Jogos casuais são públicos por defeito; o criador pode marcar privado na criação (`create-game { isPublic:false }`).
- Jogos privados não aparecem em `live-games`/lobby e `watch-game` devolve `game_not_found` (não revela existência).
- Só jogos `playing` públicos aparecem na lista; jogos `starting` não.
- Um jogo terminado ainda em memória (janela de 5 min) pode ser assistido (mostra resultado). Depois disso `watch-game` devolve `game_not_found` e o frontend faz fallback para o detalhe público da API.
- Espectadores são só de leitura: `make-move`, `resign`, `offer-draw`, `accept-draw`, `decline-draw` devolvem `not_a_player`.
- Um jogador não pode assistir ao próprio jogo (`already_player`).
- Guests podem assistir (após `join`). Utilizadores bloqueados não passam o `join`.
- Desconexão de espectador não afeta relógios, grace period nem liquidação.
- Reconexão: frontend reenvia `watch-game`; servidor substitui socket sem duplicar contagem por identidade.
- Limites: `MAX_SPECTATORS_PER_GAME=100`, `MAX_WATCHING_PER_IDENTITY=3`.
- Atualizações de `live-games` e `spectators-update` limitadas a 1/s (throttle).

### Erros novos

| Código | Significado |
|---|---|
| `already_player` | o espectador já participa no jogo |
| `too_many_spectators` | limite de espectadores do jogo atingido |
| `too_many_watching` | limite de jogos assistidos pela identidade atingido |


## Fase 13 - jogo contra bot (simples)

Evento cliente -> servidor:

- `create-bot-game { level: 1|2, color: 'white'|'black'|'random', clockSeconds?, isPublic? }`
  - cria um jogo `type:'bot'` imediatamente em estado `playing`.
  - valida??o igual a `create-game` (cor/clock/isPublic), `level` s? 1 ou 2.
  - rate limit igual a `create-game`; aplica `already_in_game`.
  - se exceder `MAX_BOT_GAMES` (default 10) devolve `server_busy`.

Comportamento:
- O bot n?o ? utilizador (sem id/wallet/rank/entrada/pr?mio). Joga apenas caminhos de `getLegalMoves` pelo mesmo caminho normal (`playMove`).
- N?vel 1 (F?cil): escolha aleat?ria. N?vel 2 (Normal): prefere capturas/promo??es/evitar recaptura imediata simples, com ~10% de jogadas aleat?rias.
- O bot move ap?s atraso aleat?rio `BOT_DELAY_MIN_MS..BOT_DELAY_MAX_MS` (default 500-1200ms, 0 em testes). Atraso n?o conta no rel?gio.
- Rel?gio s? para o humano; bot n?o tem rel?gio. Timeout do humano termina com `timeout` e vit?ria do bot.
- Desist?ncia do humano termina normalmente (`resigned`). Se o humano desconectar, aplica-se o grace period normal e no fim perde por `abandoned`.
- Proposta de empate ao bot: bot responde ap?s atraso; aceita se a pol?tica de empate o permitir, caso contr?rio emite `draw-declined`.
- Bot nunca prop?e empate nem desiste.
- Jogos bot s?o p?blicos por defeito (`isPublic:true`) mas podem ser privados (`isPublic:false`) como casual.
- Jogos bot existem s? em mem?ria e perdem-se no restart do servidor.

Snapshot / live:
- `game.type` pode ser `bot`.
- `players.white/black` inclui `isBot:boolean` e `botLevel:number|null` (1/2 quando bot).
- `legalMoves` s? para o humano no seu turno; espectadores n?o recebem `legalMoves`.

Persist?ncia (s? humano registado):
- in?cio: `POST /api/internal/games` com `type:'B'`, `uuid`, `player1_id/player2_id` conforme cores, `bot_level`, `is_public`.
- fim: `POST /api/internal/games/:uuid/finish` com `winner_id` = id do humano quando ganhou, ou `null` quando o bot ganhou/empate; `end_reason` normal.
- convidados n?o s?o persistidos. Sem entrada, sem pr?mio, sem rank, sem journal ranked.

Novos c?digos de erro:
- `server_busy` - limite de jogos contra bot atingido.


## Fase 14 - torneios (tempo real, base)

Cliente -> servidor:
- tournament-subscribe { tournamentId }
- tournament-unsubscribe { tournamentId? }
- tournament-checkin { tournamentId, matchId }

Servidor -> cliente:
- my-tournament-matches [ { tournamentId, tournamentName, matchId, round, roundLabelKey, opponent{nickname,rank}, deadlineAt, serverNow, rematch, yourColor } ]
- tournament-match-ready (mesma forma)
- tournament-match-update { tournamentId, matchId, checkedIn:['you'|'opponent'] }
- tournament-match-start { tournamentId, matchId, gameId }
- tournament-walkover { tournamentId, matchId, winner:'you'|'opponent', reason }
- tournament-advanced { tournamentId, ... }
- tournament-eliminated { tournamentId, ... }
- tournament-finished { tournamentId, champion{nickname}, youAreChampion, prize }
- tournament-cancelled { tournamentId }
- tournament-bracket { tournamentId, status, bracket, champion }

Regras:
- Coordenador WS desativado por omissao (TOURNAMENTS_REALTIME_ENABLED=false).
- WS nunca altera dinheiro/rank/bracket; API e source of truth.
- Jogos de torneio: type tournament, publicos, sem draw-offer (draw_not_allowed), snapshot inclui tournament{id,name,round,roundLabel,rematch}.
- Check-in so para jogadores registados do match; already_in_game se tiver outro jogo ativo.
- Start: POST /api/internal/games (type T, uuid) + POST /api/internal/tournaments/{id}/matches/{match}/game, idempotente.
- Walkover por deadline: 1 presente ganha; nenhum -> maior seed (fallback id menor). Rota interna walkover; falha ambigua enfileira outbox.
- Restart: journal de torneio enfileira finish draw_agreed/winner null (workaround API) no arranque.

Erros novos: `tournaments_disabled`, `match_not_found`, `match_not_ready`, `deadline_passed`, `too_many_subscriptions`, `already_in_game`, `not_a_player`, `invalid_payload`, `rate_limited`, `draw_not_allowed`.

### Sincronização e liquidação

- O coordenador consome `GET /api/internal/tournament-events?after_id={cursor}` para receber as alterações administrativas `started` e `cancelled`; polling da lista pública de torneios `in_progress` continua como reconciliação.
- O feed é interno e autenticado por `X-Service-Token`. O cursor persistente é por id crescente e só avança depois da reconciliação do evento; a API limita cada resposta a 100 eventos. Falhas ao atualizar o torneio mantêm o evento para nova tentativa.
- O `settlement` de `game-settled` para jogos `tournament` inclui `tournament: { tournament_id, match_id, status, champion_id, match_winner_id, round, rematch_count, tournament_prizes, result }`. `result` é do ponto de vista do jogador branco (`player1`): `champion`, `advanced`, `eliminated`, `rematch` ou `unknown`.
- `you` contém rank antes/depois, variação, prémio e saldo do próprio jogador. O WS só emite os valores recebidos da API; não calcula nem aplica alterações financeiras ou de bracket.
- Em jogos ranked, `wallet-updated` é emitido depois da API confirmar a entrada, o reembolso/cancelamento ou a liquidação; o saldo incluído vem da resposta da API.
- Finish de torneio usa `journal.json` + `outbox.json`; o worker de outbox também arranca quando torneios realtime estão ligados e `RANKED_ENABLED=false`. Falhas de walkover só são notificadas após a API confirmar a operação. Falhas definitivas de finish (`404`, `409` ou `422`) ficam em dead-letter para reconciliação; não são anunciadas como settlement.
- `tournament-advanced`, `tournament-eliminated` e `tournament-finished` são mensagens pessoais baseadas na resposta de finish/walkover da API. `tournament-bracket` contém o quadro público atualizado.
