# Glossário (pt-PT)

Termos oficiais da interface e das mensagens do projeto. Usar de forma consistente em API, frontend, WebSocket, docs e dados semeados.

| EN / uso interno | pt-PT |
|---|---|
| user | utilizador |
| player | jogador |
| guest | convidado |
| admin | administrador |
| log in | iniciar sessão |
| log out | terminar sessão |
| register | registar |
| password | palavra-passe |
| profile | perfil |
| screen | ecrã |
| file | ficheiro |
| wallet | carteira |
| balance | saldo |
| deposit | depósito / depositar |
| withdraw | levantamento / levantar |
| transaction | transação |
| fee | comissão |
| entry fee (tournaments) | taxa de inscrição |
| entry (competitive games) | entrada |
| prize | prémio |
| prize pool | bolsa de prémios |
| ranked | competitivo |
| casual | casual |
| bot | bot |
| rank (position/score) | classificação / posição / pontos (conforme contexto) |
| leaderboard | classificação |
| tournament | torneio |
| bracket | quadro |
| round | ronda |
| quarter-final | quartos de final |
| semi-final | meias-finais |
| final | final |
| champion | campeão |
| match / game | jogo / partida |
| move | jogada |
| board | tabuleiro |
| pawn | peão |
| king | dama |
| capture | captura |
| resign | desistir |
| draw | empate |
| offer draw | propor empate |
| spectator | espectador |
| win / loss | vitória / derrota |
| blocked | bloqueado |
| history | histórico |
| settings | definições |
| statistics | estatísticas |
| cancel | cancelar |
| confirm | confirmar |
| save | guardar |
| search | pesquisar |
| filter | filtrar |
| loading | a carregar |
| try again | tentar novamente |
| not found | não encontrado |

## Notas

- **Moeda:** o valor inicial de `currency_name` e `currency_symbol` é **Coins** (singular apresentado como **1 Coin**). A interface lê o nome e o símbolo das definições e usa `CurrencyAmount`; não fixa rótulos monetários no código. Nunca usar DC ou Dama Coins.
- **"Dama"** é a peça promovida (rei) no jogo de damas; a moeda nunca usa essa palavra.
- **Formato:** idioma `pt-PT`; datas e horas com `Intl.DateTimeFormat('pt-PT')` (dd/mm/aaaa, 24 h); números com `Intl.NumberFormat('pt-PT')`; valores monetários em euros como `9,00 €`. Timestamps guardados em UTC; só a apresentação muda.
- **Identificadores técnicos** (código, rotas, campos JSON, nomes de eventos, códigos de erro, colunas BD, nomes de ficheiros, variáveis de ambiente) permanecem em inglês.
