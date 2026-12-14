# Contrato da API REST

Versão: Fases 3–4, adaptada ao Lab 05. Prefixo: `/api`. Respostas em JSON.

Autenticação: `Authorization: Bearer <Sanctum token>`. Tokens expiram ao fim de
7 dias por omissão (`SANCTUM_EXPIRATION`, em minutos). Endpoints internos
usam `X-Service-Token` e **nunca** aceitam um token de jogador em substituição.

Erros de validação seguem
`{ "message": "...", "errors": { "campo": ["..."] } }`. Erros de autenticação,
autorização e limite de pedidos usam `{ "message": "...", "errors": {} }`.

## Autenticação e sessão

| Método | Rota | Protecção | Sucesso | Erros principais |
|---|---|---|---|---|
| `POST` | `/api/register` | público, `throttle:register` | `201` | `422` validação/duplicados; `429` limite |
| `POST` | `/api/login` | público, `throttle:login` | `200` | `422` credenciais inválidas; `403` conta bloqueada; `429` limite |
| `POST` | `/api/logout` | `auth:sanctum`, conta não bloqueada | `200` | `401` anónimo; `403` bloqueada |
| `GET` | `/api/users/me` | `auth:sanctum`, conta não bloqueada | `200` | `401` anónimo; `403` bloqueada |
| `PUT` | `/api/users/me` | `auth:sanctum`, conta não bloqueada | `200` | `401`, `403`, `422` validação |
| `GET` | `/api/metadata` | público | `200` | — |

### Registo

```json
POST /api/register
{
  "name": "Ana Silva",
  "nickname": "ana-silva",
  "email": "ana@example.com",
  "password": "password",
  "password_confirmation": "password"
}
```

Cria sempre um jogador não bloqueado com rank inicial `1000`. Campos `role`,
`blocked` e `rank` recebidos do cliente são ignorados. A resposta `201` contém
`token`, `token_type` (`Bearer`) e `user` no formato `UserResource`.

### Login e logout

```json
POST /api/login
{ "email": "test@example.com", "password": "password" }
```

O sucesso (`200`) devolve `token`, `token_type` e `user` no formato
`UserResource`. Credenciais inválidas ou de uma conta apagada logicamente
devolvem `422`; uma conta bloqueada devolve `403` com uma mensagem explícita.
Login e registo permitem cinco tentativas por minuto por email e endereço IP.

O logout revoga apenas o token Bearer utilizado nesse pedido.

### Perfil

`GET /api/users/me` devolve `{"data": UserResource}`. O formato base do recurso
é `id`, `name`, `nickname`, `email`, `role`, `rank`, `photo_url` e `created_at`.
`blocked` e `deleted_at` só são enviados a administradores. Passwords e tokens
nunca fazem parte do recurso.

```json
PUT /api/users/me
{
  "name": "Ana Costa",
  "nickname": "ana-costa",
  "photo_url": null
}
```

Todos os campos são opcionais, mas os campos enviados têm de ser válidos.
`POST /api/files/userphoto` aceita uma imagem `photo` (`jpeg`, `png`, `jpg`,
`gif`, máximo 2 MB) e devolve `photo_url` no formato `/storage/photos/<ficheiro>`.
`PATCH /api/users/{id}/photo-url` aceita `photo_url` nullable, guarda apenas o
basename no campo e elimina o ficheiro anterior do disco public. A alteração
requer autenticacao e aplica a `UserPolicy` (self ou admin). A alteração de password aceita
`password`, `password_confirmation` e `current_password`; a password actual é
obrigatória e validada sempre que existe uma nova password.

## Configuração pública

| Método | Rota | Protecção | Sucesso | Erros principais |
|---|---|---|---|---|
| `GET` | `/api/settings/public` | público | `200` | — |

```json
{
  "data": {
    "currency": { "name": "Coins", "symbol": "Coins" },
    "exchange_rate": 10,
    "fee_percent": 10
  }
}
```

A tabela `settings` é a fonte de verdade em runtime; `config/checkers.php` é o
fallback quando a chave não existe. Alterações via `SettingsService::put()`
invalidam a cache de 5 minutos.

## Carteira e pagamentos

Todas as rotas de carteira exigem `auth:sanctum` e conta não bloqueada.

| Método | Rota | Protecção | Sucesso | Erros principais |
|---|---|---|---|---|
| `GET` | `/api/wallet` | autenticado, não bloqueado | `200` | `401`, `403` |
| `GET` | `/api/wallet/transactions` | autenticado, não bloqueado | `200` | `401`, `403`, `422` |
| `POST` | `/api/wallet/deposit` | autenticado, não bloqueado, `throttle:wallet-deposit` | `201` | `401`, `403`, `422`, `429`, `503` |
| `POST` | `/api/wallet/withdraw` | autenticado, não bloqueado, `throttle:wallet-withdraw` | `201` | `401`, `403`, `422`, `429`, `503` |

Limites: 10 depósitos e 5 levantamentos por minuto, por utilizador.

### Carteira

`GET /api/wallet` devolve:

```json
{
  "data": {
    "balance": 190,
    "currency": { "name": "Coins", "symbol": "Coins" },
    "exchange_rate": 10,
    "fee_percent": 10
  }
}
```

O campo `balance` é um inteiro em Coins. A carteira é criada com saldo `0` no registo,
na criação administrativa de utilizador ou no primeiro acesso à carteira.

### Histórico

`GET /api/wallet/transactions` aceita `type` (`deposit`, `withdrawal`,
`reversal`), `status` (`pending`, `completed`, `failed`), `from` e `to` no
formato `Y-m-d` (`to` não pode ser anterior a `from`), `page` (mínimo 1) e
`per_page` (1–100, por omissão 15). Só devolve transações do utilizador
autenticado, ordenadas por `created_at` e `id` decrescentes.

Cada item usa `TransactionResource`:

```json
{
  "id": 1,
  "type": "deposit",
  "status": "completed",
  "amount": 90,
  "balance_after": 90,
  "fee": 10,
  "euro_value": 10,
  "payment_type": "MBWAY",
  "payment_reference": "915785345",
  "game_id": null,
  "tournament_id": null,
  "failure_reason": null,
  "created_at": "2026-11-25T23:00:00.000000Z",
  "updated_at": "2026-11-25T23:00:00.000000Z"
}
```

`amount` é positivo para depósitos/reversões e negativo para levantamentos;
`fee` é a comissão em Coins. A resposta inclui `links` e `meta` da paginação Laravel.

### Depósito e levantamento

```json
POST /api/wallet/deposit
{ "type": "MBWAY", "reference": "915785345", "value": 10 }
```

```json
POST /api/wallet/withdraw
{ "type": "MB", "reference": "45634-123456789", "value": 9 }
```

`type` aceita `MBWAY`, `PAYPAL`, `IBAN`, `MB` e `VISA`. `value` é um inteiro
de 1 a 99, em euros. A referência é validada localmente antes da chamada ao
gateway:

| `type` | Formato da referência |
|---|---|
| `MBWAY` | `^9\d{8}$` |
| `PAYPAL` | email válido |
| `IBAN` | `^[A-Z]{2}\d{23}$` |
| `MB` | `^\d{5}-\d{9}$` |
| `VISA` | `^4\d{15}$` |

A chave de idempotência é opcional e pode vir do campo `idempotency_key` ou do
cabeçalho `Idempotency-Key`. É guardada por utilizador (`{user_id}:{chave}`);
repetir a mesma chave devolve a transação original e não chama o gateway outra
vez. Reutilizar a chave noutro tipo de operação devolve `422`.

Sucesso (`201`):

```json
{
  "data": { "...": "TransactionResource" },
  "balance": 190
}
```

Depósito: valor bruto = `value × exchange_rate`; crédito =
`floor(valor_bruto × (100 − fee_percent) / 100)`; comissão = bruto − crédito.
Com os valores por omissão, `10 €` creditam `90 Coins` e registam `10 Coins` de
comissão. A transação fica `pending` até o gateway responder `201`; só então o
crédito entra no saldo.

Levantamento: valor bruto = `value × exchange_rate`; débito =
`ceil(valor_bruto × 100 / (100 − fee_percent))`; comissão = débito − bruto.
Com os valores por omissão, `9 €` debitam `100 Coins` (comissão `10 Coins`) e `1 €`
debita `12 Coins` (comissão `2 Coins`). O saldo é verificado e debitado
atomicamente antes da chamada ao gateway. Saldo insuficiente devolve `422`
com `errors.balance`.

Mapeamento do gateway `POST {GATEWAY_URL}/api/payments` e
`POST {GATEWAY_URL}/api/withdraws` com payload `{type, reference, value}`:

- `201`: transação `completed`.
- `422`: erros do gateway normalizados para `errors` e transação `failed`; no
  levantamento o débito é revertido por uma transação `reversal`.
- Outros códigos HTTP: `503` com `{ "message": "...", "errors": {} }`; depósito
  fica `failed` e levantamento é revertido.
- Timeout/erro de ligação: `503`, mas a transação fica `pending` com
  `failure_reason`. Não há reenvio automático; a reconciliação é manual para
  evitar duplicar uma operação ambígua.

## Recursos de utilizadores

As rotas usam `auth:sanctum` e recusam utilizadores bloqueados. O middleware
`role:admin` protege operações administrativas; a `UserPolicy` autoriza acesso
ao próprio utilizador ou ao administrador.

| Método | Rota | Anónimo | Jogador | Administrador | Sucesso |
|---|---|---:|---:|---:|---:|
| `GET` | `/api/users` | `401` | `403` | permitido | `200` |
| `POST` | `/api/users` | `401` | `403` | permitido | `201` |
| `GET` | `/api/users/{id}` | `401` | próprio: permitido; outro: `403` | permitido | `200` |
| `PUT`, `PATCH` | `/api/users/{id}` | `401` | próprio: permitido; outro: `403` | permitido | `200` |
| `PATCH` | `/api/users/{id}/photo-url` | `401` | próprio: permitido; outro: `403` | permitido | `200` |
| `DELETE` | `/api/users/{id}` | `401` | `403` | permitido | `204` |

Jogadores só podem editar `name`, `nickname` e `photo_url` no recurso próprio.
Administradores também podem editar `email`. `role`, `blocked` e `rank` não
são atribuíveis nestes pedidos. A eliminação administrativa é soft delete.

## Jogos e histórico (Fase 3)

`games.type`: `C` casual, `R` ranked, `B` bot, `T` tournament. `games.status`:
`PE` pending, `PL` playing, `E` ended, `I` interrupted (também usado para
cancelamento). `player1_id` representa as brancas/creator e `player2_id` as
pretas; `null` identifica um convidado.

### Rotas públicas e de jogador

| Método | Rota | Protecção | Sucesso | Erros principais |
|---|---|---|---|---|
| `GET` | `/api/games` | pública | `200` | `422`, `429` |
| `GET` | `/api/games/{game}` | participantes sempre; outros só em jogos `E` públicos de `C`, `R` ou `T` | `200` | `403`, `404` |
| `GET` | `/api/users/me/games` | `auth:sanctum`, não bloqueado | `200` | `401`, `403`, `422` |
| `GET` | `/api/leaderboard` | pública | `200` | `429` |
| `GET` | `/api/players/{user}` | pública | `200` | `404` |

Decisão de visibilidade (D-45): a lista é pública e contém apenas jogos
terminados, públicos e de tipos `C`, `R` e `T`; jogos de bot ficam fora. O
detalhe authorized participantes em qualquer estado e espectadores apenas nos
jogos terminados e públicos. Nenhum destes recursos expõe `email`, `balance`,
`blocked` ou `role` de outros utilizadores.

`GET /api/games` e `GET /api/games/{game}` devolvem `GameResource` com
`player1`, `player2` e `winner` resumidos a `id`, `nickname` e `photo_url`,
`moves` para replay, `ranks`, `duration_seconds`, `entry_fee` e `prize`.
`moves` é devolvido como o array JSON guardado no jogo. O formato demonstrado
pela escrita interna é `{ "from": 1, "to": 5 }`, com casas numeradas de 1 a 32;
o frontend apresenta os itens por ordem como `from-to`. O exemplo não inclui
um marcador de captura, pelo que a API não permite distinguir todas as capturas
para apresentar `x`. O `GameSeeder` actual inclui também `33-29`, fora dessa
faixa; o frontend mostra os valores recebidos sem os normalizar.

`GET /api/users/me/games` aceita `type` (`C`, `R`, `B`, `T`), `result`
(`won`, `lost`, `draw`), `from`, `to`, `opponent` (id ou nickname), `page` e
`per_page` (1–50, por omissão 15). Só inclui jogos terminados do autenticado,
ordenados por `ended_at` e `id` decrescentes. `GameResource` acrescenta
`opponent`, `your_result`, `your_rank_change`, `your_prize` e
`duration_seconds`.

`GET /api/leaderboard` ordena por `rank` desc, depois `wins` desc e `id` asc;
exclui contas bloqueadas, eliminadas e administradores. Cada entrada contém
`position`, `id`, `nickname`, `photo_url`, `rank`, `games` e `wins`.

`GET /api/players/{user}` devolve `id`, `nickname`, `photo_url`, `rank`,
`position`, `games_played`, `wins`, `draws`, `losses` e `win_rate` (`%` com uma
casa decimal). Contas bloqueadas, eliminadas ou administradores devolvem `404`.

### Escrita de jogos

As rotas Lab 05 `POST /api/games`, `PUT|PATCH /api/games/{game}` e
`DELETE /api/games/{game}` continuam registadas, mas devolvem `403` com
`Games can only be written by the game server.`. Só o servidor WebSocket cria
e fecha jogos, através das rotas internas.

### Rotas internas (servidor WebSocket)

Todas exigem `X-Service-Token` igual a `SERVICE_TOKEN` (`config`); faltando,
inválido ou com apenas um token de jogador, devolvem `401` com
`{ "message": "...", "errors": {} }`.

| Método | Rota | Sucesso | Erros principais |
|---|---|---|---|
| `GET` | `/api/internal/auth/verify` | `200` | `401` token de jogador ausente/inválido; `403` bloqueado |
| `POST` | `/api/internal/games` | `201`; `200` se `uuid` repetido | `401`, `403`, `422`, `409` |
| `POST` | `/api/internal/games/{uuid}/finish` | `200` (também em retry) | `401`, `404`, `409`, `422` |
| `POST` | `/api/internal/games/{uuid}/cancel` | `200` (também em retry) | `401`, `404`, `409` |

`GET /api/internal/auth/verify` recebe o `Authorization: Bearer <token>` do
jogador e devolve `data.id`, `nickname`, `role`, `rank`, `balance` e `blocked`.

`POST /api/internal/games`:

```json
{
  "uuid": "5b0f...",
  "type": "R",
  "player1_id": 1,
  "player2_id": 2,
  "bot_level": null,
  "is_public": true
}
```

O jogo é criado em `PL` com `began_at = now()`. Para `R`, a entrada
`ranked_entry_fee` é debitada a cada jogador via `WalletService` com transação
`game_entry` e `game_id`. Saldo insuficiente devolve `422` com
`errors.player1_id` ou `errors.player2_id` nomeando o jogador (D-43); nada é
cobrado e o jogo não fica gravado. Jogos `R` e `T` exigem dois jogadores
registados e diferentes; `C` e `B` aceitam convidados (`null`), mas exigem pelo
menos um jogador registado. Um `uuid` repetido devolve o jogo existente com
`200`, sem cobrar outra vez (D-44).

`POST /api/internal/games/{uuid}/finish`:

```json
{
  "winner_id": 1,
  "end_reason": "captured",
  "moves": [{ "from": 1, "to": 5, "path": [1, 5], "captured": [], "color": "white" }],
  "player1_moves": 12,
  "player2_moves": 11,
  "ended_at": "2026-11-27T12:00:00Z"
}
```

`winner_id` é `null` num empate e exige um `end_reason` de empate. O vencedor
tem de ser um dos dois jogadores. Num único `DB::transaction`: atualização
condicional atómica `PL -> E` (linhas afetadas verificadas), gravação de
resultado/movimentos/tempo, Elo e atualização dos ranks para `R`/`T`, e prémio
ou reembolso para `R`. Um segundo `finish` para um jogo já `E` devolve o
resultado gravado com `200` e não altera nada (D-44). Um jogo `I` ou `PE` devolve
`409`.

A resposta inclui `data` (`GameResource`) e `settlement` com `winner_id`,
`winner_nickname`, `rank_changes` (`before`, `after`, `delta`), `prize`,
`refunds` e `balances`. Jogos `T` chamam o hook de bracket da Fase 4 dentro da
mesma transação, mas não movem dinheiro: a entrada foi cobrada no registo do
torneio.

`POST /api/internal/games/{uuid}/cancel` muda `PE` ou `PL` para `I`, reembolsa
as entradas de `R` com transações `game_refund` e é idempotente. Cancelar um
jogo `E` devolve `409`.

### Uso pelo servidor WebSocket (Fase 10)

- `POST /api/internal/games` é chamado com `type: "C"`, `bot_level: null`,
  `is_public: true` e `player1_id`/`player2_id` correspondentes às brancas e às
  negras; convidados entram como `null`.
- Só se persiste quando pelo menos um dos lados tem `id`; jogos entre dois
  convidados não geram registo na API.
- `POST /api/internal/games/{uuid}/finish` envia `moves` com
  `{ from, to, path, captured, color }` por jogada e `player1_moves`/
  `player2_moves` como contagem de meios-movimentos de cada cor.
- `winner_id` é traduzido da cor vencedora; se o vencedor for convidado
  (`id: null`) contra um jogador registado, a API não o consegue representar e o
  fim não é gravado. O mesmo acontece a fins sem vencedor que não sejam um dos
  motivos de empate conhecidos (por exemplo, ambos os lados abandonaram).
  O servidor registra um aviso e mantém o resultado apenas em memória.
- As chamadas são best-effort, com retries assíncronos por jogo; uma falha da
  API nunca bloqueia a partida em curso.

### Regras económicas e Elo

- Ranked: entrada de `5 Coins` por jogador ao começar; vitória paga `2 × 5 = 10 Coins`
  ao vencedor; empate devolve `5 Coins` a cada um; cancelamento devolve `5 Coins` a
  cada um. A plataforma fica com `0 Coins`.
- Exemplo de vitória com saldo `100 Coins`: jogador A `100 − 5 + 10 = 105 Coins`;
  jogador B `100 − 5 = 95 Coins`.
- Exemplo de empate com saldo `100 Coins`: ambos `100 − 5 + 5 = 100 Coins`.
- Elo: `E = 1 / (1 + 10^((Rb − Ra)/400))`,
  `novo = max(0, round(Ra + K × (S − E)))`, com `S = 1/0.5/0`.
  Valores de `rank_initial`, `rank_k` e `ranked_entry_fee` vêm de `settings`.
- Exemplo com ranks iguais (`1000`, `K = 32`): vitória dá `1016`/`984`; empate
  mantém `1000`/`1000`.
- Exemplo com ranks `800` e `1200`: `E ≈ 0,0909`; vitória do jogador de `800`
  dá `round(800 + 32 × 0,9091) = 829` e `1171` ao adversário.
- Arredondamento (D-46): `round()` do PHP (metade para cima em valor
  absoluto), aplicado depois do cálculo e antes do limite mínimo `0`.
- `game_entry`, `game_prize` e `game_refund` são tipos de transação com
  `game_id`; `balance_after` é sempre o saldo depois da operação.

## Administração (Phase 5)

Base: `/api/admin`, autenticado (`auth:sanctum`), não bloqueado, role `A` (anónimo `401`, utilizador `U` com `403`).

- `GET /api/admin/users` (lista paginada, filtros: search, role, blocked, deleted, rank_min/max, created_from/to, sort, direction)
- `GET /api/admin/users/{id}` (detalhe + wallet balance, jogos/wins/draws/losses, torneios, últimas 10 transações/jogos)
- `POST /api/admin/users` (cria utilizador; cria wallet; log `user_created`)
- `PATCH /api/admin/users/{id}/block` (body `{reason}` obrigatório; revoga tokens; logs)
- `PATCH /api/admin/users/{id}/unblock` (limpa campos de bloqueio; logs)
- `PATCH /api/admin/users/{id}/role` (body `{role}` U|A; safeguards; logs)
- `PATCH /api/admin/users/{id}/note` (body `{note}` nullable; logs)
- `DELETE /api/admin/users/{id}` (soft delete + safeguards + revoga tokens; logs)
- `POST /api/admin/users/{id}/restore` (logs)
- `GET /api/admin/settings` / `PUT /api/admin/settings` (parcial; `fee_percent` e chaves desconhecidas rejeitadas; logs por chave)
- `GET /api/admin/logs` (filtros admin_id, action, target_type, date_from/to)
- `GET /api/admin/stats?from=&to=` (métricas agregadas; cache curto)
- `GET /api/admin/ledger` (filtros; inclui `totals`)
- `GET /api/admin/ledger/export` (CSV)
- `GET /api/admin/ledger/reconciliation` (read-only)
- `GET /api/admin/transactions/{id}`

Safeguards: admin não se pode bloquear/eliminar/demover a si próprio; último admin activo protegido; utilizador com jogo em curso ou inscrição em torneio activo não pode ser eliminado (usar bloqueio). Eliminação é soft delete.

## Fases futuras

Motor de regras e jogo em tempo real (Fases 9–14) ficam fora deste ponto. O bracket de torneio já tem hook no fecho de jogos `T`.

## Torneios (Fase 4)

- `GET /api/tournaments` — público; lista paginada com filtros opcionais `status`.
- `GET /api/tournaments/{id}` — público; detalhe, participantes e bracket.
- `GET /api/users/me/tournaments` — autenticado; torneios em que o utilizador está inscrito.
- `POST /api/tournaments/{id}/join` — autenticado; inscreve ou é idempotente, cobrando a entrada uma vez.
- `DELETE /api/tournaments/{id}/join` — autenticado; retira inscrição aberta e reembolsa a entrada uma vez.

Rotas administrativas protegidas por Sanctum, conta não bloqueada e role `A`:

- `POST /api/admin/tournaments`
- `PUT /api/admin/tournaments/{id}`
- `POST /api/admin/tournaments/{id}/start`
- `POST /api/admin/tournaments/{id}/cancel`

A criação exige `name`, `entry_fee`, `max_players` (`4`, `8` ou `16`) e
`prize_scheme`, além de permitir `starts_at`. O esquema deve somar `100 %`.
Só pode iniciar um torneio completamente preenchido; no início, jogadores são
semeados por rank e gerado um bracket com eliminação simples. Cancelamento antes
do início reembolsa todas as entradas.

Rotas internas protegidas por `X-Service-Token`:

- `GET /api/internal/tournaments/{id}/next-matches`
- `POST /api/internal/tournaments/{id}/matches/{match}/game`
- `POST /api/internal/tournaments/{id}/matches/{match}/walkover`

O fim de um jogo `T` avança o bracket na mesma transação do resultado. Jogos de
torneio não cobram entrada nem atribuem prémio de jogo; prémios usam
`tournament_prize` e cancelamentos/refusões usam `tournament_refund`.

### Limitações observadas pelo frontend

- `GET /api/players/{user}` não devolve `created_at`; a data de adesão pública
  não está disponível. O perfil próprio pode obter essa data de `/api/users/me`.
- `GET /api/users/me/games` devolve apenas jogos `E` e o filtro `result` aceita
  apenas `won`, `lost` e `draw`; jogos interrompidos (`I`) não aparecem no
  histórico nem podem ser filtrados por este endpoint.
- `TournamentDetailResource` expõe `game_uuid` nos matches, mas não o `game_id`.
  A rota de detalhe `/api/games/{game}` usa a chave primária do jogo, pelo que o
  cliente não consegue criar um link de detalhe fiável a partir desse UUID.
- `GET /api/users/me/tournaments` usa `TournamentResource`, que não inclui a
  fase alcançada nem o prémio ganho. O cliente deriva esses valores do detalhe,
  dos jogadores e do bracket quando esses dados existem.
- O cálculo de prémios do bracket interpreta as percentagens não-finais como
  pagamento por match e paga ao vencedor da final o saldo restante do pool.
  Isto pode divergir da percentagem `champion` configurada; por exemplo, no
  esquema semeado para 4 jogadores cada vencedor de semifinal recebe 30% e o
  campeão recebe o restante 40%, apesar de `champion` estar configurado como
  70%. O frontend mostra o esquema configurado, não altera os pagamentos.
- A inscrição atribui o seed como `players_count + 1`; depois de uma saída, esse
  valor pode repetir um seed ainda ocupado. O frontend apresenta os seeds
  devolvidos pela API sem os corrigir.
