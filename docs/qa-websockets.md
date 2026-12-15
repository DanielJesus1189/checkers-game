# QA — WebSockets (Fase 10: jogo casual)

Verificações automatizadas:

- `cd websockets && npm test` — 61 testes `node:test` (46 das regras, 1 de
  ligação e 14 de integração Socket.IO).
- `cd websockets && npm run lint`
- `cd frontend && npm run lint`
- `cd frontend && npm run build`

## Automatizado

- [x] Convidado recebe `guestKey` do servidor e alcunha `Convidado-XXXX`
- [x] A mesma `guestKey` mantém a identidade e retoma o lugar
- [x] Criar e entrar num jogo atribui cores, inicia o relógio e o turno
- [x] `legalMoves` chega apenas a quem joga
- [x] Jogada fora do turno devolve `not_your_turn`
- [x] Desistência termina com `resigned` e vencedor adversário
- [x] Proposta + aceitação de empate termina com `draw_agreed`
- [x] Política `fpd` limita o empate por acordo a ≤8 peças com damas dos dois lados
- [x] Separação e reconexão emitem `player-disconnected`/`player-reconnected`
- [x] Vários separadores da mesma identidade não contam como abandono
- [x] Expiração do período de graça termina com `abandoned`
- [x] Relógio esgotado termina com `timeout` e vencedor adversário
- [x] Token válido entra como registado e persiste o início do jogo (API simulada)
- [x] Token inválido/bloqueado devolve `invalid_token`/`blocked` sem fallback
- [x] Falha de rede ao validar o token devolve `internal_error` (não `invalid_token`)

## Manual no browser (pendente)

Pré-requisitos: API (`php artisan serve`), WebSocket (`npm run dev` em
`websockets/`) e frontend (`npm run dev` em `frontend/`), com
`SERVICE_TOKEN` igual nos dois serviços.

1. Abrir `/games/lobby` sem sessão. Confirmar que entra como convidado, que a
   mensagem de convidado aparece e que o avatar/nav mostra "Jogar".
2. Criar um jogo de 5 minutos com as brancas. Confirmar o cartão "O teu jogo" e
   o botão Cancelar. Abrir uma janela anónima, entrar no mesmo jogo e verificar
   que ambas as janelas passam para o tabuleiro e que o criador vê as negras do
   adversário.
3. Jogar uma sequência simples em cada lado. Confirmar relógio a descer só no
   lado do turno e histórico de jogadas.
4. Premir "Propor empate" antes de ambos jogarem: botão desactivado. Jogar uma
   vez de cada lado numa posição com mais de 8 peças: continua desactivado.
   Confirmar a mensagem de ajuda.
5. Recarregar a página do jogo: deve retomar o mesmo lugar, com o relógio e o
   tabuleiro correctos.
6. Fechar um dos dois separadores de um jogador com dois abertos: o adversário
   não deve ver aviso de desconexão.
7. Fechar todos os separadores de um jogador: o adversário vê o aviso com
   contagem decrescente; reabrir dentro do período de graça remove o aviso.
8. Deixar expirar o período de graça: resultado `abandoned` e vencedor o lado
   que ficou ligado.
9. Desistir via diálogo de confirmação e confirmar `game-over` nos dois lados.
10. Com um jogador registado e outro convidado, terminar um jogo por captura e
    confirmar que aparece no histórico do registado (API ligada).
11. Jogo entre dois convidados: confirmar que não aparece no histórico e que a
    partida funciona normalmente.
12. Verificar layout móvel do lobby e do tabuleiro, rotação do tabuleiro para as
    negras, foco por teclado e textos em pt-PT.

## Notas

- O resultado fica em memória 5 minutos após o fim; recarregar depois disso
  mostra "Jogo indisponível".
- Reiniciar o servidor WebSocket perde jogos em memória; a API mantém apenas os
  jogos já finalizados.
- Se uma sessão válida receber "A sessão expirou. Inicia sessão novamente.",
  confirmar que `SERVICE_TOKEN` tem o mesmo valor em `api/.env` e
  `websockets/.env` e reiniciar o servidor WebSocket; sem o token, a API rejeita
  todos os pedidos internos e o servidor emite `internal_error`. Com o token
  errado, a API responde `401` e o servidor emite `invalid_token`.

## Fase 11 — checklist ranked (manual)
- [ ] Dois utilizadores registados com saldo entram em /games/ranked e recebem match-found + game-change ranked.
- [ ] POST /internal/games confirmado antes do jogo ficar playing.
- [ ] Saldo insuficiente: erro ranked_insufficient_balance.
- [ ] Rejeição 422 no create: lado afetado notificado; outro volta à fila.
- [ ] Falha ambígua create: cancel tentado; sem dupla cobrança.
- [ ] Fim ranked: game-over settlement=pending, depois game-settled + wallet-updated.
- [ ] Crash/restart com journal: cancels enfileirados.
- [ ] Ledger admin reconcilia fee/prize/refund.


## Fase 12 — checklist espectadores (manual)

- [ ] Abrir dois browsers como jogadores e um terceiro como espectador; confirmar lista "Ao vivo" atualiza em tempo real.
- [ ] Assistir jogo a meio: snapshot completo, tabuleiro, relógios, jogadas, último lance, sem botões de ação.
- [ ] Confirmar que o espectador não recebe legalMoves/draw/wallet/settlement (inspeção de eventos).
- [ ] Espectador tenta ação (não aplicável na UI); servidor rejeita com not_a_player.
- [ ] Contagem de espectadores atualiza com vários separadores (mesma identidade conta 1) e ao sair.
- [ ] Jogo casual privado: não aparece na lista e watch-game devolve "Jogo não encontrado".
- [ ] Jogo ranked aparece na lista e é assistível.
- [ ] Inverter tabuleiro no modo espectador.
- [ ] Fim de jogo durante assistência mostra resultado sem saldo/rank.
- [ ] Desconexão/reconexão de jogador mostra banner ao espectador.
- [ ] Reload/reconexão do espectador retoma o jogo.
- [ ] Limite por jogo/identidade (baixar MAX_SPECTATORS_PER_GAME/MAX_WATCHING_PER_IDENTITY).
- [ ] Guest espectador funciona; utilizador bloqueado não passa o join.
- [ ] Jogador abre /games/:id/watch do próprio jogo e é redirecionado para /games/:id.
- [ ] Não-jogador abre /games/:id e é redirecionado para /games/:id/watch.


## Fase 13 - Bot (manual)

- [ ] Criar jogo contra bot n?vel F?cil (brancas/pretas/aleat?rio) e confirmar que come?a logo.
- [ ] Criar jogo contra bot n?vel Normal; confirmar que o bot responde ap?s jogada humana.
- [ ] Quando bot tem brancas, faz a primeira jogada ap?s pequeno atraso (indicador "O bot est? a pensar...").
- [ ] Bot faz apenas jogadas legais (inclui captura obrigat?ria/m?xima e multi-captura numa sequ?ncia).
- [ ] Promo??o funciona normalmente quando o bot atinge a ?ltima linha.
- [ ] Desistir termina o jogo com resultado correto.
- [ ] Deixar o tempo humano esgotar termina com derrota por tempo; bot n?o perde por tempo.
- [ ] Fechar tab durante jogo bot e voltar: jogo restaura (reload) enquanto servidor ativo.
- [ ] Propor empate: bot responde (aceita s? quando pol?tica permite; caso contr?rio recusa).
- [ ] Jogo bot p?blico aparece em Ao vivo como "Contra bot"; espectadores veem tabuleiro mas sem legalMoves.
- [ ] Jogo bot privado n?o aparece em Ao vivo e n?o pode ser assistido por URL.
- [ ] Hist?rico/detalhe (utilizador registado) mostra tipo "Contra bot" e oponente "Bot F?cil/Normal"; resultado correto quando bot ganha.
- [ ] Carteira e rank n?o mudam ap?s jogo contra bot.
- [ ] Convidado consegue jogar contra bot; jogo n?o ? persistido.
- [ ] Layout mobile ok no tabuleiro e p?gina /games/bot.

## Fase 14 — torneios (manual, pendente)

Pré-requisitos adicionais: API migrada (`php artisan migrate`), quatro contas
com saldo suficiente, um administrador e `TOURNAMENTS_REALTIME_ENABLED=true`
apenas no ambiente de QA. A migração foi validada na base de testes; não foi
executada na base de dados de deployment. Manter desativado em produção até
concluir esta lista e reconciliar o livro-razão.

- [ ] Criar torneio de quatro jogadores; confirmar que jogadores convidados não podem participar.
- [ ] Entrar com quatro perfis e iniciar pelo painel admin; confirmar aviso de partida pronta sem recarregar a página.
- [ ] Confirmar presença nos dois perfis; jogo público inicia apenas depois de a API criar e associar o UUID.
- [ ] Abrir um terceiro browser como espectador; confirmar badge/contexto de torneio e que não recebe `legalMoves` nem dados pessoais de settlement.
- [ ] Fazer uma jogada e terminar por desistência/captura; confirmar `game-over` pendente, depois `game-settled`, saldo/rank/prémios e avanço conforme a API.
- [ ] Forçar empate por sequência de teste; confirmar que a API abre desforra, troca `player1/player2` e o frontend mostra cores trocadas.
- [ ] Deixar um jogador sem confirmação; confirmar W.O. após `MATCH_CHECKIN_SECONDS`, vencedor correto e uma única alteração no quadro/razão.
- [ ] Deixar ambos sem confirmação; confirmar desempate por seed e fallback por id, definido pelo WS, com resultado gravado apenas pela API.
- [ ] Reiniciar o WS durante jogo/outbox pendente; confirmar recuperação de journal/outbox e ausência de match preso.
- [ ] Iniciar e cancelar torneios pelo admin enquanto WS corre; confirmar feed `tournament-events`, notificação e atualização do bracket.
- [ ] Repetir walkover e finish; confirmar idempotência, sem duplicação de transações ou prémios.
- [ ] Abrir relatório de reconciliação do ledger admin e confirmar saldos/transações do torneio.
