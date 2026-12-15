# Decisões por defeito (usar se não houver outra decisão registada)

Os nomes de pasta na implementação são `api/`, `websockets/` e `frontend/`
(como na base Lab 05); não usar `websocket/` ou nomes antigos.

Tudo isto vive na tabela `settings` (editável por admin), exceto onde indicado.

## Moeda e câmbio
- Nome: **Coins**, símbolo `Coins`. Valores guardados como **inteiros** (sem decimais).
- Câmbio: **1 € = 10 Coins** (`exchange_rate`).
- Comissão da plataforma: **10 %** por omissão (`fee_percent` = 10); o administrador pode configurá-la entre 0 e 99 %.

## Depósito
- Jogador escolhe `value` em € (inteiro 1-99), tipo e referência de pagamento.
- Chamada ao gateway com `value` = valor em €.
- Crédito: `value × exchange_rate × (1 − 0,10)` Coins. Ex.: 10 € → 90 Coins.
- Comissão registada em Coins: `value × exchange_rate × 0,10` (10 € → 10 Coins).

## Levantamento
- Jogador escolhe `value` em € (inteiro 1-99) a **receber** no gateway.
- Débito da carteira: `ceil(value × exchange_rate / 0,9)` Coins. Ex.: 9 € → 100 Coins.
- Comissão registada: débito − `value × exchange_rate` (9 € → 10 Coins).
- Só permitido com saldo suficiente. Reverter o débito se o gateway falhar.

## Rank
- Elo simplificado: rank inicial **1000**, K = **32** (`rank_k`), mínimo 0.
- Esperado `E = 1 / (1 + 10^((Rb − Ra)/400))`; novo rank `Ra + K × (S − E)` arredondado; vitória S=1, empate S=0,5, derrota S=0.
- Atualizado só em **ranked** e **jogos de torneio**, dentro da transação de fecho do jogo.

## Jogos ranked
- Entrada: **5 Coins** por jogador (`ranked_entry_fee`), debitada ao iniciar.
- Vitória: vencedor recebe **2 × entrada** (10 Coins). Empate: cada um recebe a entrada de volta. Cancelado antes de começar: reembolso total.
- Matchmaking: emparelha o primeiro jogador compatível da fila com diferença de rank ≤ 200 que alarga com o tempo de espera.

## Torneios
- Eliminação simples, **8 jogadores** (4, 8 ou 16 configurável), entrada **10 Coins** (definida por torneio).
- Prémios sobre o total arrecadado (`pool`): vencedores dos quartos de final **5 %** cada, vencedores das meias-finais **10 %** cada, campeão **60 %**. (Para 4 jogadores: meias 15 % cada, campeão 70 %; configurável como JSON por torneio.)
- Cancelado antes de começar: reembolso total das entradas.
- Jogo de torneio: público, conta para o rank, sem empates (em empate joga-se desempate rápido ou vence quem tiver melhor rank, definir na implementação e registar).

## Tempo
- **10 minutos** por jogador por jogo (`game_clock_seconds` = 600), sem incremento.
- Período de graça para reconexão: **60 s** (`reconnect_grace_seconds`); depois, derrota por abandono.
- Fim do tempo = derrota por tempo.

## Autenticação
- Laravel Sanctum, tokens pessoais. O servidor WebSocket valida o token chamando `GET /api/internal/auth/verify` com o token de serviço.
- Servidor WebSocket ↔ API: cabeçalho `X-Service-Token` com o valor de `SERVICE_TOKEN` (env, igual nos dois lados).

## Infra
- Uma única instância do servidor WebSocket com estado dos jogos em memória (e persistência periódica do estado/jogadas para recuperação). Escalar horizontalmente fica como evolução documentada no relatório (adaptador Redis).
- SQLite em modo WAL.
