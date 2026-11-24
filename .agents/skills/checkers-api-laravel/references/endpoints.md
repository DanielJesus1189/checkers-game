# Endpoints da base e extensões

## Já existentes

- `POST /api/login`
- `POST /api/logout`
- `GET /api/users/me`
- `GET /api/metadata`
- `GET|POST|PUT|DELETE /api/games`
- `GET|POST|PUT|DELETE /api/users`

As rotas `games` e `users` estão protegidas por `auth:sanctum`; por agora o
conjunto mínimo expõe apenas leitura (`index/show`). Escritas completas e roles
chegam na Fase 1.

## Fase 1

- `POST /api/register`
- perfil público/privado e password
- bloqueio de utilizadores
- middleware/guardas por role

## Fases futuras

- carteira e pagamentos
- leaderboard
- jogos internos/finalização
- torneios
- administração e ledger
