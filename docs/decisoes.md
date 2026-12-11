# Decisões de arquitetura e de negócio

Registo das decisões fechadas na **Fase 0**. Servem de fonte de verdade para a implementação e para o relatório.

Os valores por defeito vêm de `.agents/skills/checkers-phase-workflow/references/defaults.md`. Tudo o que é configurável fica na tabela `settings` (editável pelo administrador) e é espelhado, no arranque, em `api/config/checkers.php` a partir de variáveis de ambiente. O código nunca fixa estes valores.

## Moeda e câmbio

| ID | Decisão | Valor | Justificação |
|---|---|---|---|
| D-01 | Nome e símbolo da moeda | **Coins** (`Coins`), guardada como inteiro sem decimais | Valores inteiros eliminam erros de vírgula flutuante em saldos e prémios. |
| D-02 | Taxa de câmbio | **1 € = 10 Coins** (`exchange_rate`) | Câmbio simples (10×) e permite a entrada ranked de 5 Coins, que corresponde a 0,50 €. |
| D-03 | Comissão da plataforma | **10 %** (`fee_percent`), fixa pelo enunciado | É um requisito do enunciado, aplicado nos dois sentidos. |

## Depósitos e levantamentos

| ID | Decisão | Valor | Justificação |
|---|---|---|---|
| D-04 | Depósito | Jogador indica `value` em € (inteiro 1–99), tipo e referência; crédito = `value × exchange_rate × (1 − 0,10)` Coins; comissão registada = `value × exchange_rate × 0,10` Coins | A comissão é retida no momento do depósito e fica visível no livro-razão. |
| D-05 | Levantamento | Jogador indica `value` em € (inteiro 1–99) a receber; débito = `ceil(value × exchange_rate / 0,9)` Coins; comissão = débito − `value × exchange_rate` | O arredondamento para cima garante os 10 % exatos sem criar frações de Coins nem saldo negativo. |
| D-06 | Ordem no levantamento | Validar saldo → debitar dentro de `DB::transaction` → chamar o gateway → reverter o débito se o gateway falhar | O saldo fica bloqueado antes da chamada externa; a reversão mantém a carteira consistente. |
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
| D-30 | Autoridade do jogo | O servidor WebSocket valida cada jogada com o motor e propaga o estado; o cliente só envia a intenção | Impede batotas e mantém jogadores e espectadores sincronizados. |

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
| D-39 | Idempotência | Chave opcional guardada por utilizador como `{user_id}:{chave}`; repetir devolve a transação original e não repete o gateway | Evita duplos créditos/débitos em retries; chaves não são partilhadas entre jogadores. |
| D-40 | Resultado do gateway | `201` conclui; `422` → `errors` + transação falhada/reversão; outros códigos → `503`; timeout → `503` com transação `pending` | O cliente recebe erros úteis; uma resposta ambígua nunca é reenviada automaticamente. |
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
| D-50 | `fee_percent` nao editavel | Mostrado no admin, mas `PUT /api/admin/settings` rejeita alteracoes; fixo pelo enunciado | Evita alterar retroativamente a regra de comissoes. |
| D-51 | Settings editaveis (admin) | `currency_name`, `currency_symbol`, `exchange_rate`, `ranked_entry_fee`, `rank_k`, `rank_initial`, `game_clock_seconds`, `reconnect_grace_seconds` | Apenas estes campos sao alteraveis; alteracoes afetam apenas operacoes futuras. |
| D-52 | Safeguards de utilizador | Admin nao pode bloquear/eliminar/demover-se a si proprio; ultimo admin ativo protegido; utilizador com jogo em curso (`PE`/`PL`) ou inscricao em torneio ativo nao pode ser eliminado (bloquear em alternativa); eliminacao e soft delete | Protege integridade operacional. |
| D-53 | Auditoria admin | Toda acao de escrita admin cria registo em `admin_logs` (quem/o que/alvo/old-new/ip/timestamp), append-only | Rastreabilidade das operacoes administrativas. |
| D-54 | Reconciliation (ledger) | Verifica (a) soma de transacoes completadas == saldo da wallet, (b) cadeia `balance_after` coerente por utilizador (ordem `created_at,id`) | Deteccao de inconsistencias; endpoints read-only. |
| D-55 | Definicao de "ativo" em stats | Utilizador ativo na janela = jogou jogo terminado/interrompido na janela ou teve transacao na janela (aproximacao) | Metricas operacionais para dashboard admin. |
| D-56 | Foto de perfil | `photo_url` guarda apenas o basename no disco public em `photos/` e é servido em `/storage/photos/` pela API | Mantem URLs simples, eliminacao segura de ficheiros anteriores e compatibilidade Lab 06. |
| D-57 | Codigos de papel | `A` (admin) e `U` (utilizador) | Alinha o enum de utilizador com os enums letter-coded do projecto e o Lab 06. |
| D-58 | Token no frontend | O token Sanctum fica em `localStorage` sob `token` | Mantém a sessão após reload e permite restaurar o utilizador antes da primeira navegação. |
| D-59 | Autorizacao de utilizadores | Controller actions usam `#[Authorize]`; `/api/admin/*` continua protegido por `role:admin` | Combina a sintaxe Lab 06 com a protecao administrativa existente do projecto. |

## Decises de idioma e moeda (2026)

| ID | Deciso | Valor | Justificao |
|---|---|---|---|
| D-60 | Idioma da aplicao | **Portugus (Portugal, pt-PT)** em toda a UI, mensagens de erro/validao da API e WebSocket, dados semeados e documentao de utilizador | Consistncia para o pblico-alvo e entrega acadmica em PT; termos normalizados em docs/glossario.md. |
| D-61 | Locale tcnico | APP_LOCALE=pt_PT, APP_FALLBACK_LOCALE=pt_PT, APP_FAKER_LOCALE=pt_PT; ficheiros lang/pt_PT/* e lang/pt_PT.json | Mensagens de framework (validao, auth, paginao, erros JSON) em pt-PT; Carbon/Faker validados no ambiente de desenvolvimento. |
| D-62 | Nome da moeda virtual | **Coins** (singular **1 Coin**), smbolo/nome de apresentao Coins; sem abreviatura "DC" | Remove a ambiguidade com "dama" (pea promovida) e simplifica a leitura; valores continuam inteiros. |
| D-63 | Formatos de apresentao | Datas/nmeros com Intl pt-PT (dd/mm/aaaa, 24 h); euros como 9,00 ; montantes como 90 Coins | Formatao consistente com pt-PT sem dependncias extra; timestamps guardados em UTC. |
