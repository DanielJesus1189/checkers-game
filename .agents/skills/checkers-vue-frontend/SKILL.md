---
name: checkers-vue-frontend
description: "Frontend Vue 3.5/Vite 8/Pinia 4/Router 5/Tailwind 4/shadcn-vue/vue-sonner baseado no Lab 05: páginas em src/pages, stores setup-style, inject socket/api, token persistido, guards requiresAuth, Socket.IO e JavaScript."
---

# Frontend Vue

## Stack e estrutura

- JavaScript; não usar TypeScript.
- `src/pages/<area>/<Page>.vue`
- `src/stores/api.js`, `auth.js`, `socket.js`, `game.js`
- `src/components/ui/` para componentes shadcn-vue.
- `src/components/game/` fica reservado ao tabuleiro real nas fases futuras.
- `src/main.js`: cria `appSettings`, axios base, Socket.IO e injeta `socket` e `appSettings`.
- `vite.config.js`: alias `@`.
- vue-sonner para sucesso/erro; não substituir by alert().

## Autenticação

- Guardar o token em `sessionStorage` sob `token`; não cachear o utilizador em localStorage.
- Restaurar sessão com `_firstRoute`, `reloadLocalToken()` e `loadCurrentUser()`.
- POST `/api/login` gera o token; GET `/api/users/me` devolve o utilizador.
- POST `/api/logout` revoga o token atual.
- A API usa `Authorization: Bearer <token>`.

## Socket.IO

- URLs: `VITE_WS_BASE_URL`, `VITE_API_BASE_URL`, `VITE_WEB_BASE_URL`.
- `socket` store mantém `joined`, `connected`, `emitJoin`, `emitLeave`,
  `handleConnection`.
- Em `connect`, emitir `join` com o Sanctum token; nunca enviar o utilizador.
- No logout emitir `leave` e limpar a sessão.
- Reagir a `auth-error`, `join-confirmed`, `games`, `game-change`,
  `game-error` e `game-over`.

## Jogo

O frontend apresenta o estado e envia comandos ao WebSocket; não importa nem
implementa regras de jogo. O servidor aplica a única regraset hardcoded.
