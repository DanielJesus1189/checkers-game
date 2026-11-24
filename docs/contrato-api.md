# Contrato da API REST

Versão: adaptada ao Lab 05. Prefixo: `/api`. JSON.

Erros seguem `{ "message": "...", "errors": { campo: [...] } }`.
Autenticação: `Authorization: Bearer <Sanctum token>`.
Endpoints internos futuros usam `X-Service-Token`.

## Endpoints existentes da base

| Método | Rota | Protecção | Estado |
|---|---|---|---|
| `POST` | `/api/login` | público | implementado na migração |
| `POST` | `/api/logout` | `auth:sanctum` | implementado |
| `GET` | `/api/users/me` | `auth:sanctum` | implementado |
| `GET` | `/api/metadata` | público | implementado |
| `GET` | `/api/games` | `auth:sanctum` | leitura autenticada mínima |
| `GET` | `/api/games/{id}` | `auth:sanctum` | leitura autenticada mínima |
| `GET` | `/api/users` | `auth:sanctum` | leitura autenticada mínima |
| `GET` | `/api/users/{id}` | `auth:sanctum` | leitura autenticada mínima |
| `POST` | `/api/register` | público | reservado à Fase 1 |

Os recursos `games` e `users` já não são públicos. Os métodos de escrita
`store/update/destroy` ficam reservados aos controlos de papel da Fase 1.

## Modelo existente de login

```json
POST /api/login
{ "email": "test@example.com", "password": "password" }
```

Resposta:

```json
{
  "token": "1|...",
  "token_type": "Bearer",
  "user": {
    "id": 2,
    "name": "Test User",
    "nickname": "test",
    "role": "player",
    "blocked": false,
    "rank": 1000
  }
}
```

## Jogos

`games.type` usa enums literais:

- `C`: casual
- `R`: ranked
- `B`: bot
- `T`: tournament

`games.status` usa:

- `PE`: PEnding
- `PL`: PLaying
- `E`: Ended
- `I`: Interrupted

`player1_id` representa as brancas/creator; `player2_id` representa as pretas.

## Reservado à Fase 1

- `POST /api/register`
- logout e perfil completos
- middleware de papel para administrador
- utilizadores bloqueados

## Reservado à Fase 2 em diante

- wallet/transactions, deposit/withdraw
- ranked/torneio, prémios, leaderboard
- endpoints internos `/api/internal/*`

Quando uma rota ou payload mudar, atualizar este documento no mesmo trabalho.
