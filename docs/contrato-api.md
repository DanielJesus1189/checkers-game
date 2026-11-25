# Contrato da API REST

Versão: Fase 2, adaptada ao Lab 05. Prefixo: `/api`. Respostas em JSON.

Autenticação: `Authorization: Bearer <Sanctum token>`. Tokens expiram ao fim de
7 dias por omissão (`SANCTUM_EXPIRATION`, em minutos). Endpoints internos
futuros usam `X-Service-Token`.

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
é `id`, `name`, `nickname`, `email`, `role`, `rank`, `avatar` e `created_at`.
`blocked` e `deleted_at` só são enviados a administradores. Passwords e tokens
nunca fazem parte do recurso.

```json
PUT /api/users/me
{
  "name": "Ana Costa",
  "nickname": "ana-costa",
  "avatar": null
}
```

Todos os campos são opcionais, mas os campos enviados têm de ser válidos.
`avatar` é uma string nullable (sem upload). A alteração de password aceita
`password`, `password_confirmation` e `current_password`; a password actual é
obrigatória e validada sempre que existe uma nova password.

## Configuração pública

| Método | Rota | Protecção | Sucesso | Erros principais |
|---|---|---|---|---|
| `GET` | `/api/settings/public` | público | `200` | — |

```json
{
  "data": {
    "currency": { "name": "Dama Coins", "symbol": "DC" },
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
    "currency": { "name": "Dama Coins", "symbol": "DC" },
    "exchange_rate": 10,
    "fee_percent": 10
  }
}
```

O campo `balance` é um inteiro em DC. A carteira é criada com saldo `0` no registo,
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
`fee` é a comissão em DC. A resposta inclui `links` e `meta` da paginação Laravel.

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
Com os valores por omissão, `10 €` creditam `90 DC` e registam `10 DC` de
comissão. A transação fica `pending` até o gateway responder `201`; só então o
crédito entra no saldo.

Levantamento: valor bruto = `value × exchange_rate`; débito =
`ceil(valor_bruto × 100 / (100 − fee_percent))`; comissão = débito − bruto.
Com os valores por omissão, `9 €` debitam `100 DC` (comissão `10 DC`) e `1 €`
debita `12 DC` (comissão `2 DC`). O saldo é verificado e debitado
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
| `DELETE` | `/api/users/{id}` | `401` | `403` | permitido | `204` |

Jogadores só podem editar `name`, `nickname` e `avatar` no recurso próprio.
Administradores também podem editar `email`. `role`, `blocked` e `rank` não
são atribuíveis nestes pedidos. A eliminação administrativa é soft delete.

## Jogos

As rotas actualmente expostas são apenas de leitura; todas exigem
`auth:sanctum` e conta não bloqueada. Regras mais específicas ficam para a
Fase 3.

| Método | Rota | Protecção | Sucesso |
|---|---|---|---|
| `GET` | `/api/games` | `auth:sanctum` | `200` |
| `GET` | `/api/games/{id}` | `auth:sanctum` | `200` |

`games.type`: `C` casual, `R` ranked, `B` bot, `T` tournament. `games.status`:
`PE` pending, `PL` playing, `E` ended, `I` interrupted. `player1_id` representa
as brancas/creator e `player2_id` representa as pretas.

## Fases futuras

Leaderboard, fecho de jogos com rank/prémios, histórico avançado, torneios,
administração de configurações e endpoints internos `/api/internal/*` ficam
fora da Fase 2. A Fase 3 começa pelo fecho idempotente de jogos e actualização
atómica de rank/prémios.
