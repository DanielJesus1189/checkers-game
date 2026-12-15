# Decisões de arquitetura e de negócio

Registo das decisões fechadas na **Fase 0**. Servem de fonte de verdade para a implementação e para o relatório.

Os valores por defeito vêm de `.agents/skills/checkers-phase-workflow/references/defaults.md`. Tudo o que é configurável fica na tabela `settings` (editável pelo administrador) e é espelhado, no arranque, em `api/config/checkers.php` a partir de variáveis de ambiente. O código nunca fixa estes valores.

## Moeda e câmbio

| ID | Decisão | Valor | Justificação |
|---|---|---|---|
| D-01 | Nome e símbolo da moeda | **Coins** (`Coins`), guardada como inteiro sem decimais | Valores inteiros eliminam erros de vírgula flutuante em saldos e prémios. |
| D-02 | Taxa de câmbio | **1 € = 10 Coins** (`exchange_rate`) | Câmbio simples (10×) e permite a entrada ranked de 5 Coins, que corresponde a 0,50 €. |
| D-03 | Comissão da plataforma | **10 % por omissão** (`fee_percent`), configurável nas definições | A mesma percentagem é aplicada aos depósitos e levantamentos; só afeta operações futuras. |

## Depósitos e levantamentos

| ID | Decisão | Valor | Justificação |
|---|---|---|---|
| D-04 | Depósito | Jogador indica `value` em € (inteiro 1–99), tipo e referência; crédito = `floor(bruto × (100 − fee_percent) / 100)`; comissão = bruto − crédito | A comissão configurada é retida no depósito e fica visível no livro-razão. |
| D-05 | Levantamento | Jogador indica `value` em € (inteiro 1–99) a receber; débito = `ceil(bruto × 100 / (100 − fee_percent))`; comissão = débito − bruto | O arredondamento para cima mantém montantes inteiros e o saldo não negativo. |
| D-06 | Ordem no levantamento | Validar saldo → debitar dentro de `DB::transaction` → chamar o gateway → reverter apenas perante falha conhecida; resultado ambíguo mantém a transação pendente | O saldo fica reservado antes da chamada externa; uma resposta ambígua não pode causar reembolso indevido. |
| D-07 | Limites por método de pagamento | Validados localmente antes da chamada ao gateway, segundo o Anexo A | Evita pedidos inválidos e dá mensagens de erro imediatas ao jogador. |

## Rank

| ID | Decisão | Valor | Justificação |
|---|---|---|---|
| D-08 | Fórmula | Elo simplificado: `E = 1 / (1 + 10^((Rb − Ra)/400))`, novo rank = `round(Ra + K × (S − E))`, com `S = 1 / 0,5 / 0` (vitória/empate/derrota) | Fórmula conhecida, estável e fácil de explicar na defesa. |
| D-09 | Parâmetros | Rank inicial **1000**, `K = 32`, mínimo **0** (`rank_initial`, `rank_k`) | K = 32 dá progressão visível em poucos jogos sem oscilações exageradas. |
| D-10 | Quando é atualizado | Apenas em **ranked** e **jogos de torneio**, dentro da transação de fecho do jogo | Jogos casuais e contra o bot não podem inflacionar o rank. |

## Jogos ranked

| ID | Decisão | Valor | Justificação |
|---|---|---|---|
| D-11 | Taxa de entrada | **5 Coins** por jogador (`ranked_entry_fee`), debitada ao iniciar o jogo | Valor baixo para testar o circuito financeiro sem esvaziar carteiras de demonstração. |
| D-12 | Prémio | Vencedor recebe **2 × entrada (10 Coins)**; empate devolve a entrada a cada jogador; cancelamento antes do início reembolsa tudo | O prémio é exatamente o total arrecadado; a plataforma não cobra comissão extra além dos 10 % de depósito/levantamento. |
| D-13 | Matchmaking | Primeiro jogador compatível na fila com diferença de rank ≤ 200, alargando com o tempo de espera | Equilíbrio entre espera curta no início e qualidade do emparelhamento. |
| D-14 | Publicidade | Todos os jogos ranked são públicos e podem ser espetados | Requisito do enunciado. |

## Torneios

| ID | Decisão | Valor | Justificação |
|---|---|---|---|
| D-15 | Formato | Eliminação simples, **8 jogadores por omissão** (`max_players` configurável a 4, 8 ou 16), entrada **10 Coins** por torneio | Bracket simples, fácil de visualizar e de testar em tempo real. |
| D-16 | Prémios (8 jogadores) | Sobre o `pool`: vencedores dos quartos **5 % cada**, vencedores das meias **10 % cada**, campeão **60 %** | Soma 100 % (4×5 + 2×10 + 60) e premeia quem chega mais longe. |
| D-17 | Prémios (4 jogadores) | Meias-finais **15 % cada**, campeão **70 %** | Soma 100 %; com apenas 4 jogadores o 1.º prémio tem de ser mais concentrado. |
| D-18 | Prémios (16 jogadores) | 1.ª ronda **2,5 % × 8**, quartos **2,5 % × 4**, meias **5 % × 2**, campeão **60 %** | Soma 100 % (20 + 10 + 10 + 60); colmatar a lacuna dos valores por defeito, que só definia o esquema de 8. |
| D-19 | Esquema de prémios por torneio | Guardado em `tournaments.prize_scheme` (JSON) e validado para somar 100 % | Permite variantes sem alterar código e garante que o pool é distribuído por inteiro. |
| D-20 | Empates em jogos de torneio | Não há empates: em caso de empate, vence o jogador com **melhor rank**; se o rank for igual, vencem as **brancas** | Regra determinística, sem necessidade de um segundo jogo imediato; registada aqui como pedido nos valores por defeito. |
| D-21 | Não comparência | Depois de `tournament:match-ready`, o jogador tem **120 s** para entrar; caso contrário perde por W.O. | Evita bloquear o bracket inteiro por uma ausência. |
| D-22 | Cancelamento | Torneio cancelado antes de começar reembolsa a totalidade das entradas | Protege os jogadores e mantém o pool reconciliável. |

## Tempo de jogo e reconexão

| ID | Decisão | Valor | Justificação |
|---|---|---|---|
| D-23 | Relógio | **600 s por jogador** por jogo (`game_clock_seconds`), sem incremento; esgotar o tempo é derrota | Partida máxima de 20 minutos, adequada a demonstrações e testes. |
| D-24 | Período de graça | **60 s** para reconectar (`reconnect_grace_seconds`); depois é derrota por abandono | Cobre um refresh ou uma falha breve de rede sem parar o jogo demasiado tempo. |

## Autenticação e comunicação entre serviços

| ID | Decisão | Valor | Justificação |
|---|---|---|---|
| D-25 | Autenticação dos jogadores | **Laravel Sanctum** com tokens pessoais (`Bearer`) | Já incluído no Laravel, simples para SPA e revogável. |
| D-26 | Validação no servidor WebSocket | `GET /api/internal/auth/verify` com o token do jogador e `X-Service-Token`; devolve utilizador, rank e saldo | Uma única fonte de verdade para identidades e bloqueios, sem partilhar a base de dados. |
| D-27 | Anónimos | Identidade temporária `guest-<id>`; só casual, bot e espetar | Requisito do enunciado; ranked e torneios exigem conta. |
| D-28 | Credencial servidor-a-servidor | `SERVICE_TOKEN` em variável de ambiente, igual na API e no WebSocket, enviado em `X-Service-Token` | Os endpoints internos nunca ficam expostos ao frontend. |
| D-29 | WebSocket → API | HTTP JSON com `X-Service-Token`; fecho de jogo com chave de idempotência, retries com backoff exponencial e fila de reenvio | Garante que dinheiro e rank só mudam na API e que um retry não duplica efeitos. |
| D-30 | Autoridade do jogo | O servidor WebSocket aplica as regras a cada jogada e propaga o estado; o cliente só envia a intenção | Impede batotas e mantém jogadores e espectadores sincronizados. |

## Infraestrutura e portas

| ID | Decisão | Valor | Justificação |
|---|---|---|---|
| D-31 | Base de dados | **SQLite em modo WAL** (`journal_mode = WAL`, `busy_timeout = 5000`, `synchronous = NORMAL`) | Leituras concorrentes durante escritas da API, num único servidor. |
| D-32 | Instâncias do WebSocket | Uma instância com estado dos jogos em memória e persistência periódica; Redis fica documentado como evolução | Suficiente para o âmbito e para o deploy na ESTG; evita complexidade prematura. |
| D-33 | Portas locais | API `8000`, WebSocket `3001`, frontend `5173` | Separação clara e sem conflitos com ferramentas comuns. |
| D-34 | CORS | Frontend autorizado por `FRONTEND_URL` (por omissão `http://localhost:5173`) | Evita `*` em produção e mantém o desenvolvimento simples. |

## Tabela de configuração (`settings`)

| Chave | Variável de ambiente | Valor por omissão |
|---|---|---|
| `currency_name` | `CHECKERS_CURRENCY_NAME` | Coins |
| `currency_symbol` | `CHECKERS_CURRENCY_SYMBOL` | Coins |
| `exchange_rate` | `CHECKERS_EXCHANGE_RATE` | 10 |
| `fee_percent` | `CHECKERS_FEE_PERCENT` | 10 |
| `rank_initial` | `CHECKERS_RANK_INITIAL` | 1000 |
| `rank_k` | `CHECKERS_RANK_K` | 32 |
| `ranked_entry_fee` | `CHECKERS_RANKED_ENTRY_FEE` | 5 |
| `game_clock_seconds` | `CHECKERS_GAME_CLOCK_SECONDS` | 600 |
| `reconnect_grace_seconds` | `CHECKERS_RECONNECT_GRACE_SECONDS` | 60 |
| `tournament_default_players` | `CHECKERS_TOURNAMENT_DEFAULT_PLAYERS` | 8 |
| `tournament_entry_fee` | `CHECKERS_TOURNAMENT_ENTRY_FEE` | 10 |
| `service_token` | `SERVICE_TOKEN` | (segredo, sem valor por omissão) |
| `gateway_url` | `CHECKERS_GATEWAY_URL` | `https://dad-payments-api.vercel.app` |
| `gateway_connect_timeout` | `CHECKERS_GATEWAY_CONNECT_TIMEOUT` | 3 segundos |
| `gateway_timeout` | `CHECKERS_GATEWAY_TIMEOUT` | 10 segundos |

## Decisões da Fase 2 (carteira e pagamentos)

| ID | Decisão | Valor | Justificação |
|---|---|---|---|
| D-35 | Fonte de verdade das configurações | Tabela `settings` em runtime; `config/checkers.php` como fallback; cache de 5 min invalidada por `put()` | Permite alterar câmbio/comissão sem deploy sem perder valores por omissão. |
| D-36 | Arredondamento do depósito | `crédito = floor(valor_bruto × (100 − comissão%) / 100)`; comissão = bruto − crédito | Inteiros Coins sem fracções; auditoria reconcilia crédito + comissão com o valor bruto. |
| D-37 | Arredondamento do levantamento | `débito = ceil(valor_bruto × 100 / (100 − comissão%))`; comissão = débito − bruto | Garante a comissão exacta sem criar saldo negativo; `9 €` debita `100 Coins`, `1 €` debita `12 Coins`. |
| D-38 | Ordem e reversão no levantamento | Verificar saldo e debitar em `DB::transaction` antes do gateway; falha conhecida cria transação `reversal` com comissão `0` | O saldo fica reservado durante a chamada externa e a reversão é auditável. |
| D-39 | Idempotência | Chave opcional guardada por utilizador como `{user_id}:{chave}`; repetir a mesma operação e dados devolve a transação original sem repetir o gateway; reutilizar a chave noutra operação ou com payload diferente é rejeitado | Evita duplos créditos/débitos em retries; chaves não são partilhadas entre jogadores nem operações. |
| D-40 | Resultado do gateway | Só `201` conclui; `422` rejeita; `5xx`, `408`, outras respostas `2xx` e falhas de ligação ficam `pending`; `4xx` definitivo devolve `503` e reverte levantamentos | Pedidos que podem ter sido processados não são repetidos automaticamente; o operador reconcilia os resultados ambíguos. |
| D-41 | Limites de pedidos | Depósito `10/min`, levantamento `5/min`, por utilizador | Protege o gateway simulado e a carteira sem penalizar outros utilizadores. |
| D-42 | Invariante do saldo | `wallets.balance` tem `CHECK (balance >= 0)` e só `WalletService` altera saldos | Defesa em profundidade: mesmo fora da aplicação não é possível saldo negativo. |

Nota: D-06 continua válido para a ordem de operações, mas a implementação
regista também a transação `pending` antes da chamada ao gateway; a confirmação
só acontece com `201`.

## Decisões da Fase 3 (jogos e histórico)

| ID | Decisão | Valor | Justificação |
|---|---|---|---|
| D-43 | Saldo insuficiente ao iniciar ranked | **`422`** com `errors.player1_id` ou `errors.player2_id` nomeando o jogador | Mantém o formato de erro da Fase 2 e dá ao WebSocket um campo accionável; nenhuma carteira é debitada e o jogo não é gravado. |
| D-44 | Idempotência de jogos | `uuid` é a chave de criação; repetir devolve o jogo com `200`. `finish`/`cancel` repetidos devolvem o resultado gravado com `200`. No razão, chaves `game-entry:{uuid}`, `game-prize:{uuid}` e `game-refund:{uuid}`, prefixadas por `{user_id}:` | Um retry do WebSocket nunca cobra, paga ou reembolsa duas vezes. |
| D-45 | Visibilidade dos jogos | Lista pública só de jogos `E`, públicos e de tipos `C`, `R`, `T`; detalhe para participantes em qualquer estado e para todos nos jogos públicos terminados; bots fora da lista | Histórico público sem expor jogos privados/activos e sem revelar emails ou saldos. |
| D-46 | Elo e arredondamento | `E = 1/(1+10^((Rb−Ra)/400))`; `novo = max(0, round(Ra + K × (S−E)))`; `round()` do PHP, com `K`, inicial e entrada lidos de `settings` | Regra determinística e configurável; o limite `0` evita ranks negativos. |
| D-47 | Jogos de torneio na Fase 3 | Só resultado, rank e histórico; nenhuma cobrança ou prémio por jogo. Hook `advanceTournamentBracket()` no mesmo `DB::transaction` do `finish` | A entrada é cobrada no registo do torneio na Fase 4; o bracket avança atomicamente com o resultado. |
| D-48 | Histórico pessoal | `GET /api/users/me/games` inclui apenas jogos terminados; filtros `type`, `result`, `opponent`, `from`, `to` e paginação até 50 | Resultados `won/lost/draw` são bem definidos apenas para jogos terminados. |
| D-49 | Concorrência no fecho | Atualização condicional atómica `PL -> E` com verificação de linhas afetadas (SQLite ignora `lockForUpdate`) | Um segundo `finish` concorrente não pode pagar o prémio duas vezes. |

## Alterações aos valores por defeito

- **D-18**: os valores por defeito so definiam o esquema de premios para 8 e 4 jogadores; foi acrescentado um esquema reconciliado para 16 jogadores.
- **D-20** e **D-21**: os valores por defeito deixavam o desempate e a nao comparencia para a implementacao; ficam aqui registados para evitar decisoes implicitas na Fase 14.

## Decisoes da Fase 5 (administracao)

| ID | Decisao | Valor | Justificacao |
|---|---|---|---|
| D-50 | `fee_percent` editável | Administrador pode alterar `fee_percent` em `PUT /api/admin/settings`, entre `0` e `99` | A comissão inicial é 10 %; a configuração afeta apenas operações futuras. |
| D-51 | Settings editáveis (admin) | `currency_name`, `currency_symbol`, `exchange_rate`, `fee_percent`, `ranked_entry_fee`, `rank_k`, `rank_initial`, `game_clock_seconds`, `reconnect_grace_seconds` | Apenas estes campos são alteráveis; alterações afetam apenas operações futuras. |
| D-52 | Safeguards de utilizador | Admin nao pode bloquear/eliminar/demover-se a si proprio; ultimo admin ativo protegido; utilizador com jogo em curso (`PE`/`PL`) ou inscricao em torneio ativo nao pode ser eliminado (bloquear em alternativa); eliminacao e soft delete | Protege integridade operacional. |
| D-53 | Auditoria admin | Toda acao de escrita admin cria registo em `admin_logs` (quem/o que/alvo/old-new/ip/timestamp), append-only | Rastreabilidade das operacoes administrativas. |
| D-54 | Reconciliação do livro-razão | Verifica saldo e cadeia `balance_after`; inclui levantamentos pendentes (débito reservado) e identifica pagamentos pendentes para reconciliação manual | Não declara o ledger íntegro enquanto houver resultados de gateway por confirmar. |
| D-55 | Definicao de "ativo" em stats | Utilizador ativo na janela = jogou jogo terminado/interrompido na janela ou teve transacao na janela (aproximacao) | Metricas operacionais para dashboard admin. |
| D-56 | Foto de perfil | `photo_url` guarda apenas o basename no disco public em `photos/` e é servido em `/storage/photos/` pela API | Mantem URLs simples, eliminacao segura de ficheiros anteriores e compatibilidade Lab 06. |
| D-57 | Codigos de papel | `A` (admin) e `U` (utilizador) | Alinha o enum de utilizador com os enums letter-coded do projecto e o Lab 06. |
| D-58 | Token no frontend | O token Sanctum fica em `sessionStorage` sob `token` | Mantém a sessão durante a navegação e reload do separador, sem partilhar a autenticação entre separadores. |
| D-59 | Autorizacao de utilizadores | Controller actions usam `#[Authorize]`; `/api/admin/*` continua protegido por `role:admin` | Combina a sintaxe Lab 06 com a protecao administrativa existente do projecto. |

## Decises de idioma e moeda (2026)

| ID | Deciso | Valor | Justificao |
|---|---|---|---|
| D-60 | Idioma da aplicao | **Portugus (Portugal, pt-PT)** em toda a UI, mensagens de erro/validao da API e WebSocket, dados semeados e documentao de utilizador | Consistncia para o pblico-alvo e entrega acadmica em PT; termos normalizados em docs/glossario.md. |
| D-61 | Locale tcnico | APP_LOCALE=pt_PT, APP_FALLBACK_LOCALE=pt_PT, APP_FAKER_LOCALE=pt_PT; ficheiros lang/pt_PT/* e lang/pt_PT.json | Mensagens de framework (validao, auth, paginao, erros JSON) em pt-PT; Carbon/Faker validados no ambiente de desenvolvimento. |
| D-62 | Nome da moeda virtual | Nome e símbolo apresentados são lidos de `currency_name` e `currency_symbol` nas definições; sem abreviatura "DC" | Evita fixar o texto monetário na interface e remove a ambiguidade com "dama"; valores continuam inteiros. |
| D-63 | Formatos de apresentao | Datas/nmeros com Intl pt-PT (dd/mm/aaaa, 24 h); euros como 9,00 ; montantes como 90 Coins | Formatao consistente com pt-PT sem dependncias extra; timestamps guardados em UTC. |

## Decisões da Fase 9 (regras do jogo)

| ID | Decisão | Valor | Justificação |
|---|---|---|---|
| D-64 | Localização das regras | Hardcoded em `websockets/state/game.js`, com as funções puras de tabuleiro e procura de jogadas em `websockets/state/checkers.js` | Estilo Lab 05: funções simples sobre um game object mutável. Não há pacote partilhado, motor separado nem regrasets configuráveis. |
| D-65 | Captura máxima | Filtrar primeiro pelo número de peças e depois pelo número de damas; recusar sequências não maximais com `maximum_capture_required` | Cumpre a regra 7 e dá ao cliente um código estável em vez de texto. |
| D-66 | Regra das 20 jogadas | 40 meios-movimentos (20 jogadas de cada jogador) sem peão nem captura; `quietPlies` reinicia em qualquer peão ou captura | Interpretação do enunciado; confirmar a redação quando o PDF oficial estiver disponível. |
| D-67 | Regra das 12 jogadas | Exatamente 3 damas contra 1 dama; 12 movimentos do lado forte; sem exigir a diagonal principal | Simplificação documentada em `docs/regras-do-jogo.md`; reduz complexidade sem alterar o essencial do jogo. |
| D-68 | Empate por acordo | Fora das regras. `canOfferDraw(game)` só verifica se ambos já jogaram e o jogo continua; a política fica no servidor | Deixa a decisão de produto para a Fase 10 sem contaminar as regras. |
| D-69 | Regras no cliente | Nenhuma. O frontend filtra os `path` legais recebidos no snapshot por prefixo e inverte o tabuleiro na perspetiva das negras | Evita duplicar regras e divergências entre cliente e servidor. |

Nota: a correção da Fase 9 removeu o pacote partilhado. A regra de negócio
mantém-se: uma única regraset hardcoded no servidor WebSocket, sem variantes
configuráveis.

## Decisões da Fase 10 (jogo casual em tempo real)

| ID | Decisão | Valor | Justificação |
|---|---|---|---|
| D-70 | Identidade no WebSocket | Token Sanctum validado em `GET /api/internal/auth/verify`; sem token, convidado com `guestKey` gerada pelo servidor e guardada em `sessionStorage` | O cliente nunca escolhe id, alcunha ou papel; a chave permite retomar o lugar após reload. |
| D-71 | Várias ligações da mesma identidade | Chaves internas `u:<id>` e `g:<guestKey>` com um conjunto de sockets; só a última ligação a sair conta como desconexão | Suporta vários separadores e evita marcar o jogador como ausente quando fecha um deles. |
| D-72 | Identificador de jogo e sala | `crypto.randomUUID()`; sala `game-<id>` | Evita colisões e separa jogos de forma legível no adaptador Socket.IO. |
| D-73 | Relógio | Autoridade no servidor, um temporizador por jogo, tempo monotónico; só desconta o lado a jogar; começa no `join-game` | O cliente apenas anima com `serverNow`; não pode alterar tempos nem provocar timeouts. |
| D-74 | Jogadas legais | `legalMoves` só no snapshot de quem está a jogar | Reduz informação privilegiada e impede que o adversário antecipe caminhos. |
| D-75 | Empate por acordo | Política predefinida `fpd`: máximo 8 peças e pelo menos uma dama de cada lado; `DRAW_AGREEMENT_POLICY=free` remove a restrição | Evita empates imediatos em posições iniciais; a regra de produto fica fora de `state/game.js`. |
| D-76 | Abandono | Período de graça configurável; se o adversário também estiver desligado, empate com `winner: null` | Distingue saída temporária de abandono e não inventa um vencedor quando ambos saíram. |
| D-77 | Persistência casual | Best-effort, só quando há pelo menos um jogador registado; retries assíncronos nunca bloqueiam a partida | A jogabilidade não depende da API; jogos entre convidados não entram no histórico. |
| D-78 | Gaps de persistência | Não gravar vencedor convidado contra registado nem fim sem vencedor fora dos motivos de empate; registar aviso no log | A API actual exige `winner_id` de um participante e motivos de empate conhecidos; alterar a API fica para uma fase posterior. |
| D-79 | Rotas do frontend | `/games/lobby` (lobby), `/games/:id` (jogo ao vivo) e `/games/history/:id` (detalhe persistido) | Separa o jogo em memória do histórico da API e mantém o nome `game-detail` para os links existentes. |
| D-80 | Interacção do tabuleiro | O cliente envia apenas `path`; selecciona e encadeia casas filtrando os `path` de `legalMoves` por prefixo | Cumpre a autoridade do servidor sem duplicar regras; capturas múltiplas são guiadas pelos caminhos recebidos. |

## Fase 11 â€” competitivo, matchmaking e liquidaÃ§Ã£o

- D-81: A entrada ranked Ã© validada no servidor WebSocket com GET /api/internal/auth/verify (token guardado na sessÃ£o do socket) para obter rank/saldo/bloqueio actuais; a cobranÃ§a real acontece apenas no POST /api/internal/games da API.
- D-82: O emparelhamento Ã© puro (services/matchmaking.js): primeiro par compatÃ­vel por menor diferenÃ§a de rank, desempate por maior tempo de espera; janela = MATCH_RANK_WINDOW + floor(waited/matchWindowStepSeconds)*MATCH_WINDOW_STEP.
- D-83: O jogo ranked Ã© criado em memÃ³ria como starting e sÃ³ passa a playing depois de a API confirmar o POST /internal/games. O journal.json Ã© escrito (atÃ³mico) antes da chamada de criaÃ§Ã£o.
- D-84: Falha definitiva de criaÃ§Ã£o (4xx, exceto 408/429) nÃ£o cobra (transacÃ§Ã£o atÃ³mica na API); o lado com saldo insuficiente (422) recebe erro e o outro volta Ã  fila com joinedAt preservado.
- D-85: Falha ambÃ­gua de criaÃ§Ã£o (timeout/5xx/rede) tenta POST /internal/games/{uuid}/cancel com o mesmo UUID; se nÃ£o confirmar, enfileira cancelamento durÃ¡vel no outbox e notifica ambos com
anked_unavailable.
- D-86: outbox.json guarda finish/cancel durÃ¡veis (temp+rename). Worker com backoff exponencial limitado por API_RETRY_MAX_BACKOFF_SECONDS. 404/409 em cancel sÃ£o sucesso; 404/409/422 em finish vÃ£o para dead-letter com log.
- D-87: journal.json regista jogos ranked em curso; no arranque cada entrada gera cancel server_restart no outbox (refund/limpeza idempotente) e Ã© removida.
- D-88: game-over ranked inclui settlement:'pending'; game-settled/wallet-updated sÃ£o emitidos por jogador quando a API confirma o finish.
- D-89: is_public:true nos jogos ranked para compatibilidade futura com espectadores (Fase 12). Jogos ranked nÃ£o aparecem no lobby casual.
- D-90: Gap API â€” abandono bilateral sem vencedor nÃ£o tem end_reason aceite pela API. Workaround: finish ranked envia draw_agreed com winner_id:null para reembolso, mantendo bandoned em memÃ³ria/UI. Requer normalizaÃ§Ã£o futura na API.
- D-91: GET /api/settings/public jÃ¡ expÃµe
anked_entry_fee (e outros campos); o contrato de exemplo em docs/contrato-api.md estÃ¡ desactualizado (gap documental, sem alteraÃ§Ã£o de rota).


## Fase 12 — Espectadores

- D-92: Jogos casuais são públicos por defeito; criador pode marcar privado na criação (`isPublic:false`). Jogos privados não são listados nem assistíveis e devolvem `game_not_found` para não revelar existência.
- D-93: Espectadores usam sala separada `game-<id>-spectators`; jogadores permanecem em `game-<id>`. Dados pessoais (legalMoves, draw-offered/declined, game-settled, wallet-updated, settlementInfo pessoal) só vão para sala de jogadores/sockets de jogador.
- D-94: Contagem de espectadores é por identidade (múltiplos separadores contam 1), mas sockets são rastreados para cleanup correto. Limites por defeito: 100 por jogo, 3 jogos por identidade.
- D-95: `live-games` e `spectators-update` são throttled (máx. 1/s). Lista inclui apenas jogos públicos em `playing` (ranked sempre público), ordenada por espectadores desc e início mais recente.
- D-96: Jogos terminados permanecem assistíveis enquanto estão na janela de retenção em memória (5 min). Depois disso `watch-game` devolve `game_not_found` e o frontend encaminha para detalhe público da API.
- D-97: Sem chat/replay/bot/tournaments nesta fase; payload/lista são genéricos (`type`, campos públicos) para reutilizar em jogos de torneio (Fase 14).


## Decis?es da Fase 13 (bot)

| ID | Decis?o | Valor | Justifica??o |
|---|---|---|---|
| D-98 | Bot n?o ? utilizador | Sem `users`/wallet/rank/entrada/pr?mio; seat `isBot:true`, `botLevel`, `id:null` | Requisito: pr?tica sem impacto econ?mico/ranking. |
| D-99 | N?veis simples | N?vel 1 aleat?rio; N?vel 2 greedy (captura/promo??o/evitar recaptura imediata simples) + 10% aleat?rio | Bot simples por desenho; sem search tree/threads. |
| D-100 | Rel?gio s? no humano | Bot joga por atraso `BOT_DELAY_MIN_MS..MAX_MS` (default 500-1200ms), n?o consome rel?gio | Requisito; evita timeouts artificiais do bot. |
| D-101 | Persist?ncia bot | S? quando humano registado: `type:B`, `bot_level`, `winner_id` humano ou `null` (bot ganhou/empate); convidados n?o persistem | Hist?rico ?til sem criar utilizador bot. |
| D-102 | API bot win | `GameService.resolveWinner` permite `winner_id null` + motivo n?o-empate apenas para `type=B`; `GameResource/Model.isDraw` tratam isso como derrota do humano | API exigia draw reason para winner null; fix m?nimo compat?vel. |
| D-103 | Mem?ria apenas | Jogos bot n?o usam journal ranked nem outbox money; perdem-se no restart | Sem dinheiro/rank; simplicidade. |


## Decisoes da Fase 14 (torneios tempo real - base)

| ID | Decisao | Valor | Justificacao |
|---|---|---|---|
| D-104 | Coordenador WS | Feed interno de eventos administrativos com polling de reconciliação (`TOURNAMENT_POLL_SECONDS`); desativado por omissão (`TOURNAMENTS_REALTIME_ENABLED=false`) | Informa start/cancel sem ligação persistente API→WS e mantém recuperação por polling. |
| D-105 | Confirmação de presença | Janela `MATCH_CHECKIN_SECONDS` (120 s por omissão), uma presença por identidade (vários separadores contam uma vez), apenas participantes registados | Evita bloqueios e duplicação de presenças. |
| D-106 | Início de jogo | WS cria jogo `T` público com UUID e associa-o à partida pela API; só inicia o relógio após confirmação de ambas as operações | Idempotência e API como fonte de verdade. |
| D-107 | Falta de comparência | Uma presença vence; sem presenças, vence a melhor cabeça de série (menor seed), desempate por id menor; a API aplica o resultado | Regra determinística sem o WS alterar o quadro. |
| D-108 | Empates em torneios | Propostas de empate desativadas; desforra, avanço, eliminação e prémios são decididos pela API após o finish | API controla quadro, rank e prémios. |
| D-110 | Eventos administrativos | Tabela append-only `tournament_events`; feed interno paginado por cursor `after_id`, com eventos `started` e `cancelled` | Notifica o WS sem adicionar dependências de mensageria. |
| D-109 | Restart | O journal enfileira um finish `draw_agreed` com `winner_id: null` para a API reabrir a partida como desforra; o finish fica durável no outbox antes de remover o journal. | O estado da partida é perdido no restart; é um resultado de recuperação explícito, não a reprodução das jogadas interrompidas. Falhas definitivas permanecem em dead-letter para reconciliação, sem anunciar settlement. |
