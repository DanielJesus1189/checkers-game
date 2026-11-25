# Contrato da API REST

Versão: Fase 1, adaptada ao Lab 05. Prefixo: `/api`. Respostas em JSON.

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

Wallet/transactions, depósitos/levantamentos, leaderboard, fecho de jogos,
torneios e endpoints internos `/api/internal/*` ficam fora da Fase 1.
