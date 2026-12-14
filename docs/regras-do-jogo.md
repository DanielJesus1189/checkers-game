# Regras do jogo implementadas

As regras de Damas portuguesas estão **hardcoded** no servidor WebSocket:

- `websockets/state/game.js` — game object mutável, `createGame`, `joinGame`,
  `playMove`, `getLegalMoves`, `canOfferDraw`, fim de jogo e empates;
- `websockets/state/checkers.js` — funções puras de tabuleiro, procura de
  jogadas, capturas e classificação de erros;
- `websockets/state/game.test.js` — testes com `node:test`.

Não existe pacote partilhado nem motor separado. O servidor WebSocket é a
autoridade do jogo; o frontend apenas apresenta o estado e filtra os caminhos
legais recebidos no snapshot, sem implementar regras.

> **PDF oficial:** `docs/regras/RegrasDoJogoDeDamas_FPD_2026.pdf` não existe
> neste repositório. As regras abaixo seguem o enunciado da disciplina. Quando
> o PDF for adicionado, confirmar em especial a redação da regra das 20 jogadas.

## Tabuleiro

- 32 casas jogáveis numeradas de 1 a 32. No array, o índice é `square - 1`.
- Casa 1 = canto inferior direito das brancas; casa 32 = canto superior
  esquerdo das negras.
- Linha 0 = base das brancas; linha 7 = base das negras. Coluna 0 = borda
  esquerda vista pelas brancas. Uma casa é jogável quando `(row + col)` é ímpar.
- Peões brancos em 1-12 e peões negros em 21-32. As brancas jogam primeiro.
- Peões brancos movem para linhas maiores e promovem em 29-32. Peões negros
  movem para linhas menores e promovem em 1-4.
- A posição inicial tem exatamente 7 jogadas legais para cada lado.

## Regras implementadas

1. **Movimento de peão:** uma casa na diagonal para a frente, para uma casa
   livre. Nunca para trás.
2. **Movimento de dama:** qualquer número de casas livres numa diagonal, nas
   quatro direções. Não salta peças próprias.
3. **Captura obrigatória:** se o lado a jogar pode capturar, só são legais
   jogadas de captura, para peões e damas.
4. **Captura de peão:** salta uma peça inimiga adjacente **para a frente** e
   aterra na casa livre imediatamente atrás. Não captura para trás, nem dentro
   de uma captura múltipla. Pode capturar uma dama.
5. **Captura de dama:** ao longo de uma diagonal, a primeira peça encontrada
   tem de ser inimiga e ter casa livre atrás. A dama pode aterrar em qualquer
   casa livre além dela, até à peça seguinte ou à borda, e pode mudar de
   diagonal em cada passo.
6. **Captura múltipla:** a peça continua a capturar enquanto puder. As peças
   capturadas só são removidas no fim da jogada e continuam a bloquear durante
   a sequência. A casa de origem conta como livre durante a sequência. A mesma
   peça não pode ser saltada duas vezes.
7. **Máximo de peças, depois máximo de damas:** a sequência com mais peças
   capturadas é obrigatória; com o mesmo número, vence a que captura mais
   damas. Se continuar empatada, qualquer uma é legal. Uma sequência que para
   quando ainda podia continuar não é legal.
8. **Promoção:** um peão que termina a jogada na sua linha de promoção passa a
   dama e a jogada termina ali. Move como dama a partir da jogada seguinte.
9. **Vitória:** o lado a jogar perde se não tiver peças (`captured`) ou se não
   tiver nenhuma jogada legal (`blocked`).
10. **Empates:**
    - mesma posição (peças + lado a jogar) três vezes: `draw_repetition`;
    - 20 jogadas consecutivas de cada jogador sem movimento de peão nem
      captura: `draw_20_moves`;
    - regra das 12 jogadas simplificada: 3 damas contra 1 dama; se o lado forte
      não capturar em 12 dos seus movimentos, é `draw_12_move_rule`.
11. **Empate por acordo, desistência, tempo esgotado e abandono:** tratados
    pelo servidor WebSocket, fora das regras. A regra expõe apenas
    `canOfferDraw(game)`, que indica se ambos já jogaram pelo menos uma vez e o
    jogo continua.

## Fim de jogo no game object

`playMove` actualiza o próprio jogo. Quando há fim:

- `status = 'ended'`;
- `complete = true`;
- `winner = 'white' | 'black' | null` (empates ficam `null`);
- `endReason = 'captured' | 'blocked' | 'draw_repetition' | 'draw_20_moves' |
  'draw_12_move_rule'`;
- `endedAt` é preenchido.

A prioridade é: vitória/derrota, repetição tripla, regra das 12 jogadas, regra
das 20 jogadas.

## Códigos de `playMove`

- `game_over` — o jogo já terminou.
- `invalid_path` — caminho mal formado, fora do tabuleiro ou com origem igual
  ao primeiro destino.
- `illegal_move` — a jogada não respeita as regras, a origem está vazia ou tem
  uma peça do adversário.
- `capture_mandatory` — existe uma captura e foi pedido um movimento simples.
- `maximum_capture_required` — a captura não é máxima em peças ou em damas, ou
  parou antes de poder continuar.

Os códigos são estáveis; o servidor traduz para pt-PT nas mensagens visíveis.

## Simplificações e diferenças

- **Regra das 12 jogadas:** a versão oficial exige também ocupar a diagonal
  principal antes de começar a contagem. Esse detalhe fica de fora; a contagem
  começa quando a situação de 3 damas contra 1 dama aparece.
- **Empate por acordo:** a regra só indica se cada jogador já jogou pelo menos
  uma vez (`canOfferDraw`). A política de quando o empate pode ser proposto ou
  aceite é aplicada pelo servidor na Fase 10.
- **Desistência, abandono e timeout:** não pertencem às regras; são tratados
  pelo servidor WebSocket.
- **Notação de jogadas:** não implementada. O cliente envia o caminho de casas.
- **Regra das 20 jogadas:** contam-se 40 meios-movimentos (20 jogadas de cada
  jogador) sem peão nem captura.
- **PDF oficial:** o enunciado fala em «20 consecutive moves by each player»,
  interpretado como 40 meios-movimentos. A redação oficial pode contar de outra
  forma; confirmar quando o PDF for adicionado.

## Fora do âmbito desta fase

- Espectadores, ranked, bot e torneios (fases seguintes).
- Persistência de jogos e cálculo de rank/dinheiro (API).
- Interface do tabuleiro (frontend).
