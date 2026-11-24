# Contrato de eventos Socket.IO

Versão: adaptada ao Lab 05. Servidor local: `http://localhost:3001`.
Os nomes são kebab-case. O servidor não confia em objectos `user` enviados pelo cliente.

## Convenções

Casas usam 1-32. Um movimento é um caminho `path: [origem, ...aterragens]`.
O estado oficial é enviado por `game-change`.

## Ligação

O frontend cria o Socket.IO com:

```js
{
  auth: { token: localStorage.getItem('checkers_auth_token') }
}
```

O evento `join` pode enviar `{ token }`, mas o servidor valida esse token com
`GET /api/users/me` e guarda apenas os dados resolvidos no servidor.

## Cliente → servidor

| Evento | Payload | Estado |
|---|---|---|
| `join` | `{ token }` | implementado; valida Sanctum |
| `leave` | — | implementado |
| `get-games` | — | lobby futuro; devolve `games: []` |
| `create-game` | `{ type?, ... }` | stub da Fase 10 |
| `join-game` | `{ gameId }` | stub da Fase 10 |
| `leave-game` | `{ gameId }` | stub da Fase 10 |
| `move` | `{ gameId, path }` | stub da Fase 10 |
| `resign` | `{ gameId }` | stub da Fase 10 |
| `offer-draw` | `{ gameId }` | stub da Fase 10 |
| `accept-draw` | `{ gameId }` | stub da Fase 10 |
| `decline-draw` | `{ gameId }` | stub da Fase 10 |
| `spectate-game` | `{ gameId }` | stub da Fase 12 |
| `rejoin-game` | `{ gameId }` | stub da Fase 10 |

## Servidor → cliente

| Evento | Payload | Estado |
|---|---|---|
| `join-confirmed` | `{ id, name, nickname, rank }` | implementado |
| `auth-error` | `{ code, message }` | implementado |
| `games` | `Game[]` | lobby futuro; lista vazia agora |
| `game-change` | `Game` | futuro |
| `game-error` | `{ code, message }` | stubs devolvem `not_implemented` |
| `draw-offered` | `{ gameId, by }` | futuro |
| `game-over` | `{ gameId, winner, reason, rankChange?, prize? }` | futuro |

## Segurança

- Nunca aceitar `userId` enviado pelo cliente.
- Validar o token no servidor por HTTP contra a API.
- Utilizadores bloqueados recebem `auth-error`.
- A rota de socket não altera dinheiro/rank.
- Não criar importações circulares entre `events/` e `state/`; usar funções
  exportadas e estado pequeno sem dependências de volta.
