---
name: checkers-game-rules
description: "Regras hardcoded de Damas portuguesas no servidor WebSocket (websockets/state/game.js, com o auxiliar puro checkers.js): tabuleiro 1-32, getLegalMoves, playMove, captura obrigatória e máxima, promoção, vitória, empates, códigos de erro e game object mutável Lab05. Usar ao implementar, corrigir ou testar regras de jogo, validar jogadas, integrar eventos move, criar posições de teste, depurar game_over/capture_mandatory/maximum_capture_required ou explicar a numeração do tabuleiro."
---

# Regras do jogo (Damas portuguesas)

## Onde vive

- Não existe pacote partilhado nem motor separado.
- Regras e estado do jogo: `websockets/state/game.js`.
- Funções puras de tabuleiro e procura de jogadas: `websockets/state/checkers.js`
  (único ficheiro auxiliar permitido).
- Testes: `websockets/state/game.test.js` com `node:test`.
- O servidor WebSocket é a autoridade do jogo. O frontend não implementa regras:
  consome o snapshot e filtra os `path` de `legalMoves` por prefixo.

## Tabuleiro

- 32 casas jogáveis numeradas de 1 a 32. O índice do array é `square - 1`.
- Casa 1 = canto inferior direito das brancas; casa 32 = canto superior
  esquerdo das negras.
- `row = 0` é a base das brancas; `row = 7` a base das negras. `col = 0` é a
  borda esquerda vista pelas brancas. Casa jogável quando `(row + col)` é ímpar.
- Brancas: peões em 1-12, movem para linhas maiores, promovem em 29-32.
- Negras: peões em 21-32, movem para linhas menores, promovem em 1-4.
- Brancas jogam primeiro. Na posição inicial há exatamente 7 jogadas legais e
  7 respostas para cada uma.

## Game object

Objeto mutável simples, como no Lab 05:

```js
{
  id,
  creator,
  player1,
  player2,
  white,                 // jogador com as brancas (criador)
  black,                 // jogador com as negras (quem entra)
  board: Array(32),      // índice 0 = casa 1; null ou { color, king }
  turn: 'white'|'black',
  winner: 'white'|'black'|null,
  status: 'playing'|'ended',
  endReason: null|'captured'|'blocked'|'draw_repetition'|
             'draw_20_moves'|'draw_12_move_rule',
  started, complete, moves, history,
  beganAt, endedAt,
  quietPlies,
  repetition: { [posição+lado]: ocorrências },
  twelveMove: null | { color, moves }
}
```

Célula do tabuleiro: `{ color: 'white'|'black', king: boolean }` ou `null`.
`history` guarda `{ color, path, captured, promotes }`; `moves` conta jogadas.

## Funções exportadas

- `createBoard()` — tabuleiro inicial com peões brancos em 1-12 e negros em
  21-32.
- `getLegalMoves(game)` — jogadas `{ path, captured, promotes }` da vez, já com
  captura obrigatória, máximo de peças e depois máximo de damas.
- `playMove(game, path)` — `{ ok: true, move }` ou `{ ok: false, code }`; muta
  o game object: move, remove capturadas, promove, troca o turno, actualiza
  contadores/histórico e fecha o jogo se houver fim. Nunca lança por input
  inválido.
- `canOfferDraw(game)` — `true` quando ambos já jogaram e o jogo continua.
- `createGame(creator, { board, turn } = {})` — cria o jogo com o tabuleiro
  inicial e as brancas a jogar. `board`/`turn` são uma seam **só para testes**.
- `joinGame(gameId, player)` — assenta o segundo jogador como negro e marca
  `started`/`beganAt`; devolve `null` se não existir ou já estiver cheio.
- `getGames()` — lista dos jogos em memória.

Os helpers de tabuleiro `squareToCoords`/`coordsToSquare` vivem em
`checkers.js` e são usados pelos testes.

## Códigos e fins de jogo

`playMove` devolve: `game_over`, `invalid_path`, `illegal_move`,
`capture_mandatory`, `maximum_capture_required`. Não existe
`not_your_piece`: peça adversária ou casa vazia dão `illegal_move`.

Fins: `captured` (sem peças), `blocked` (sem jogadas legais), e empates
`draw_repetition`, `draw_20_moves`, `draw_12_move_rule`. O `winner` fica
`null` nos empates. Prioridade: vitória/derrota, repetição, 12 jogadas,
20 jogadas.

## Regras implementadas

1. Peão move uma casa na diagonal para a frente, para casa livre; nunca para
   trás.
2. Dama move qualquer distância livre nas quatro diagonais; não salta peças
   próprias.
3. Captura obrigatória para peões e damas.
4. Peão captura apenas para a frente; pode capturar dama.
5. Dama captura a longa distância e muda de diagonal em cada passo.
6. Captura múltipla obrigatória; capturadas bloqueiam até ao fim; a origem
   conta como livre; a mesma peça não é saltada duas vezes.
7. Máximo de peças e depois máximo de damas; parar cedo é ilegal.
8. Promoção termina a jogada; a dama move na jogada seguinte.
9. Perde quem não tem peças (`captured`) ou não tem jogada legal (`blocked`).
10. Empates: repetição tripla (posição + lado a jogar), 20 jogadas de cada
    jogador sem peão/captura (40 meios-movimentos) e 3 damas contra 1 dama com
    12 movimentos do lado forte.
11. Acordo, desistência, tempo e abandono ficam no servidor; a regra só expõe
    `canOfferDraw`.

## Testar

```bash
cd websockets
npm test
node --test state/game.test.js
```

Usar `createGame(..., { board, turn })` para posições explícitas, uma
comportamento por teste. Cobrir tabuleiro, movimentos, capturas,
quantidade/qualidade, promoção, vitória, bloqueio, empates e um playout
determinista. O teste de conexão existente (`test/connection.test.js`) também
corre em `npm test`.

## Limites

- Não criar pacote, classe, sistema de opções, notação, performance ou
  dependências.
- Não pôr regras no frontend nem devolver texto visível ao utilizador: devolver
  códigos estáveis.
- Documentar simplificações em `docs/regras-do-jogo.md` e decisões em
  `docs/decisoes.md`.
