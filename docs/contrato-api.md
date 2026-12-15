# Contrato da API REST

Versão: Fases 2–14, adaptada ao Lab 05. Prefixo: `/api`. Respostas em JSON.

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

`GET /api/users/me` devolve `{"data": UserResource}`. O formato base do recurso é `id`, `name`, `nickname`, `email`, `role`, `rank`, `photo_url` e `created_at`. Quando o utilizador autenticado consulta o próprio recurso (`/users/me` ou `/users/{id}` do próprio), inclui também `balance` (inteiro nas unidades monetárias configuradas). `blocked` e `deleted_at` só são enviados a administradores. Passwords e tokens nunca fazem parte do recurso; o saldo de outros utilizadores nunca é exposto.

## Carteira e pagamentos

Todos os endpoints de carteira exigem `auth:sanctum` e conta não bloqueada.
Depósitos têm limite de 10 pedidos/minuto e levantamentos de 5 pedidos/minuto,
por utilizador.

| Método | Rota | Sucesso | Erros principais |
|---|---|---|---|
| `GET` | `/api/wallet` | `200`, saldo e definições monetárias públicas | `401`, `403` |
| `GET` | `/api/wallet/transactions?type=&status=&from=&to=&page=&per_page=` | `200`, histórico próprio paginado | `401`, `403`, `422` |
| `POST` | `/api/wallet/deposit` | `201`, transação e saldo | `401`, `403`, `422`, `429`, `503` |
| `POST` | `/api/wallet/withdraw` | `201`, transação e saldo | `401`, `403`, `422`, `429`, `503` |

`TransactionResource` inclui `amount` assinado, `balance_after`, `fee`,
`euro_value`, `payment_type`, `payment_reference`, `game_id`, `tournament_id`,
`status` e `failure_reason`. A referência completa é devolvida apenas ao dono
da carteira e tem de ser mascarada na interface.

Payload de depósito e levantamento:

```json
{
  "type": "MB",
  "reference": "45634-123456789",
  "value": 3,
  "idempotency_key": "chave-opcional"
}
```

`Idempotency-Key` no cabeçalho tem precedência sobre `idempotency_key`. A chave
é única por utilizador. Repetir a mesma chave com os mesmos dados e operação
devolve a transação original sem chamar novamente o gateway; reutilizá-la com
outros dados ou noutra operação devolve `422`.

O `value` é um inteiro em euros, entre 1 e 99, e é enviado ao gateway sem
conversão. Os tipos são `MBWAY`, `PAYPAL`, `IBAN`, `MB` e `VISA`; a plataforma
valida localmente o formato estrutural da referência. Padrões de simulação do
gateway (por exemplo, MB WAY começado por `90`) são enviados ao gateway e não
são rejeitados localmente.

As operações usam `exchange_rate` e `fee_percent` das definições:

- bruto = `value × exchange_rate`;
- depósito: crédito = `floor(bruto × (100 − fee_percent) / 100)` e comissão = bruto − crédito;
- levantamento: débito = `ceil(bruto × 100 / (100 − fee_percent))` e comissão = débito − bruto.

Com os valores iniciais de 10 unidades por euro e 10 % de comissão, 10 € de
depósito creditam 90 unidades e 9 € de levantamento debitam 100 unidades.
Montantes são inteiros e toda a alteração de saldo escreve uma transação no
livro-razão através de `WalletService`.

O gateway só confirma sucesso com HTTP `201`; `422` é uma rejeição. `4xx`
definitivo diferente de `422` é tratado como indisponibilidade conhecida
(`503`, `error_code: gateway_unavailable`): depósito fica falhado e
levantamento é revertido. Falha de ligação, timeout, `408`, `5xx` ou resposta
`2xx` diferente de `201` é ambígua (`503`, `error_code:
payment_outcome_unknown`): a transação fica pendente, não há retry automático
nem reversão do levantamento. O mesmo tipo de operação fica bloqueado até
reconciliação. A repetição com a mesma chave apenas devolve o estado pendente.

O operador deteta transações pendentes no livro-razão admin e, após confirmar
manualmente o resultado junto do gateway, executa:

```text
php artisan payments:reconcile {transactionId} {completed|failed} --reason="motivo confirmado" --minimum-age=15
```

`failed` exige motivo e reverte levantamentos atomicamente; `completed` credita
depósitos ou conclui levantamentos. O comando não volta a chamar o gateway.

`POST /api/internal/games` devolve `settlement.balances` depois de cobrar a
entrada ranked; o WebSocket emite `wallet-updated` apenas com os saldos recebidos
da API. Reembolsos/cancelamentos e a liquidação final seguem a mesma regra.

### Administração financeira

Os endpoints abaixo exigem `auth:sanctum` e `role:admin`:

- `GET /api/admin/ledger` filtra por `type`, `status`, `user_id`, `game_id`,
  `tournament_id`, `date_from`, `date_to`, `amount_min`, `amount_max`; suporta
  ordenação e paginação. Os campos monetários são `amount`, `fee` e `euro_value`.
- `GET /api/admin/ledger/export` aplica os mesmos filtros e devolve CSV com
  referências mascaradas.
- `GET /api/admin/ledger/reconciliation` compara saldo/cadeia `balance_after`
  com os movimentos efetivos e lista `pending_transactions`; `ok` é falso se
  houver discrepâncias ou pagamentos por reconciliar.
- `GET /api/admin/stats?from=&to=` devolve totais calculados das colunas reais
  do livro-razão (`deposits_coins`, `withdrawals_coins`, `platform_fee_coins`,
  entradas/prémios/reembolsos e `total_coins_in_circulation`).
- `PUT /api/admin/settings` permite editar `exchange_rate` e `fee_percent`
  (0–99), além das restantes definições editáveis. Alterações só afetam novas
  operações.

## Torneios e endpoints internos (Fase 14)

Os endpoints de escrita internos exigem `X-Service-Token`. A API é a fonte de
verdade para estado do torneio, avanço do quadro, rank, prémios e saldos. O
servidor WebSocket não escreve diretamente esses valores.

### Leitura do quadro para o coordenador

`GET /api/internal/tournaments/{tournament}/next-matches` devolve partidas
`ready` ou `in_progress`, ordenadas por ronda e posição, com a metadata
necessária para sincronizar participantes, cores, desforras e jogos públicos:

```json
{
  "data": {
    "tournament": {
      "id": 12,
      "name": "Taça de Damas",
      "status": "in_progress",
      "max_players": 4,
      "entry_fee": 10,
      "pool": 40,
      "winner_id": null,
      "prize_scheme": { "semifinal": 30, "champion": 70 }
    },
    "players": [
      { "user_id": 3, "nickname": "Ana", "rank": 1200, "seed": 1, "eliminated_round": null }
    ],
    "matches": [
      {
        "id": 42,
        "round": 1,
        "position": 1,
        "status": "ready",
        "winner_id": null,
        "rematch_count": 0,
        "game_uuid": null,
        "checkin_deadline_at": null,
        "player1": { "id": 3, "nickname": "Ana", "rank": 1200, "seed": 1 },
        "player2": { "id": 8, "nickname": "Rui", "rank": 1100, "seed": 4 }
      }
    ]
  }
}
```

`checkin_deadline_at` é `null`: o prazo de confirmação é gerido pelo WebSocket
através de `MATCH_CHECKIN_SECONDS` e não altera a data persistida na API.
Em `ready`, `game_uuid` é `null`; em `in_progress`, identifica apenas o jogo
ativo. Cada desforra cria uma nova linha `games` ligada à mesma partida, sem
reutilizar o UUID do jogo empatado.

### Associar um jogo à partida

`POST /api/internal/tournaments/{tournament}/matches/{match}/game`

```json
{ "game_uuid": "uuid-do-jogo" }
```

Associação idempotente. O jogo tem de ser `T`, público, em curso e ter os
mesmos participantes e a mesma ordem de cores da partida `ready`. A partida
passa a `in_progress` na mesma transação que associa `games.tournament_match_id`.
Uma repetição da associação existente devolve `200`; conflito de estado ou
participantes devolve `409`.

### Vitória por falta de comparência

`POST /api/internal/tournaments/{tournament}/matches/{match}/walkover`

```json
{ "winner_id": 3 }
```

Só aceita um dos participantes numa partida `ready` de um torneio
`in_progress`. O avanço, prémio de ronda, eliminação e campeão são aplicados
por `TournamentBracketService` dentro de uma transação. Repetir após a partida
ficar terminada devolve o resultado guardado, sem duplicar transações. Uma
partida `pending`, em curso ou torneio fora de `in_progress` devolve `409`; um
match pertencente a outro torneio devolve `404`.

### Feed de alterações administrativas

`GET /api/internal/tournament-events?after_id={id}` exige `X-Service-Token`.
`after_id` é opcional (por omissão `0`) e tem de ser um inteiro não negativo.
Devolve até 100 eventos, em ordem crescente de id:

```json
{
  "data": [
    {
      "id": 17,
      "tournament_id": 12,
      "type": "started",
      "payload": { "tournament_id": 12, "name": "Taça de Damas", "status": "in_progress", "timestamp": "2026-12-15T12:00:00+00:00" },
      "created_at": "2026-12-15T12:00:00.000000Z"
    }
  ]
}
```

`started` e `cancelled` são gravados na mesma transação da alteração feita pelo
administrador. Os eventos são append-only; o consumidor mantém o cursor
`after_id` e continua a usar polling de torneios ativos como reconciliação.

### Settlement de jogos de torneio

`POST /api/internal/games/{uuid}/finish` mantém o objeto `settlement` habitual
e, para jogos `T`, inclui também:

```json
{
  "tournament_prizes": [{ "user_id": 3, "amount": 12, "round": 1, "is_final": false }],
  "tournament": {
    "tournament_id": 12,
    "match_id": 42,
    "status": "in_progress",
    "champion_id": null,
    "match_winner_id": 3,
    "round": 1,
    "rematch_count": 0,
    "tournament_prizes": [{ "user_id": 3, "amount": 12, "round": 1, "is_final": false }],
    "result": "advanced"
  }
}
```

`result` é do ponto de vista de `player1`: `champion`, `advanced`,
`eliminated`, `rematch` ou `unknown`. Em retries de um jogo terminado, a API
reconstrói esse bloco e os prémios do razão sem repetir qualquer efeito
financeiro.
