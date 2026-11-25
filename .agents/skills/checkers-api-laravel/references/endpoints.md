# Endpoints da base e extensões

## Já existentes

- `POST /api/register`
- `POST /api/login`
- `POST /api/logout`
- `GET /api/users/me`
- `PUT /api/users/me`
- `GET /api/metadata`
- `GET /api/games` e `GET /api/games/{id}` (leitura autenticada)
- `GET|POST|DELETE /api/users` (administrador) e `GET|PUT|PATCH /api/users/{id}`

As rotas protegidas usam `auth:sanctum` e o middleware `not-blocked`;
operações administrativas exigem `role:admin`. Escritas completas de jogos
chegam na Fase 3.

## Fase 1

- perfil público/privado e alteração de password
- bloqueio de utilizadores e revogação de tokens
- middleware/guardas por role e `UserPolicy`

## Fase 2

- `GET /api/settings/public` (público)
- `GET /api/wallet`
- `GET /api/wallet/transactions?type=&status=&from=&to=&page=&per_page=`
- `POST /api/wallet/deposit` (`throttle:wallet-deposit`, 10/min por utilizador)
- `POST /api/wallet/withdraw` (`throttle:wallet-withdraw`, 5/min por utilizador)

Depósitos e levantamentos aceitam `type`, `reference`, `value` e a chave de
idempotência opcional via campo `idempotency_key` ou cabeçalho
`Idempotency-Key`. Erros do gateway: `422` validação, `503` indisponibilidade
ou resultado ambíguo (transação `pending`, sem reenvio automático).

## Fases futuras

- leaderboard
- jogos internos/finalização e histórico
- torneios
- administração de configurações e ledger
