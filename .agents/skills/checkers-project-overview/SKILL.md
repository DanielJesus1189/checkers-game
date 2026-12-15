---
name: checkers-project-overview
description: "Contexto geral da plataforma Checkers DAD 2026/27 e da base Lab 05: stack Laravel 13, SQLite, Sanctum, Vue 3.5, Vite 8, Pinia 4, Router 5, Tailwind 4, shadcn-vue, Node 22/Socket.IO 4.8, arquitectura, papéis, regras económicas e layout."
---

# Checkers — visão geral

Plataforma distribuída de Damas portuguesas online, com entrega em
19 Dez 2026.

## Base de código

O projecto foi rebaseado no Lab 05 ("Multiplayer WebSockets").
Os projectos da pasta `base/lab05-multiplayer-websockets/` são temporários e
devem ser usados apenas como referência. A implementação final vive em:

```text
api/                  Laravel 13, PHP >= 8.3, Sanctum, Pest 5, Pint, Boost
websockets/           Node >= 22.18, Socket.IO 4.8, ES modules
frontend/             Vue 3.5, Vite 8, Pinia 4, Router 5, Tailwind 4
docs/                 decisões e contratos
```

O jogo da memória do Lab 05 foi removido. Foram mantidas as convenções Lab 05
de Pinia, `inject('socket')`, `inject('apiBaseURL')`, router com
`meta.requiresAuth`, nomes kebab-case dos eventos, Pest/Pint/Boost e os
componentes shadcn-vue/vue-sonner.

## Papéis

- **Anónimo**: espectar e jogar casual/bot.
- **Jogador**: autenticação, carteira, ranked, torneios e histórico.
- **Administrador**: utilizadores, configurações, torneios e auditoria.

## Stack

- API REST: Laravel 13 com SQLite em WAL.
- Tempo real: Node.js + Socket.IO.
- Frontend: Vue 3.5, Pinia 4, Vue Router 5, Tailwind 4.
- HTTP: axios no frontend.
- Pagamentos: gateway externo simulado.

## Princípios

1. `websockets/` valida jogadas e é autoridade do jogo.
2. O WebSocket aplica a única regraset hardcoded de Damas portuguesas em
   `websockets/state/game.js`; não há pacote partilhado, motor separado nem
   regrasets configuráveis.
3. Dinheiro e rank só mudam na API, numa transação atómica e idempotente.
4. Tokens Sanctum são validados no servidor por `GET /api/users/me`.
5. Todo o valor configurável vive em `settings`, com fallback no ambiente/config.

## Idioma e terminologia

- O idioma da aplicação é **Português (Portugal, pt-PT)**. Todo o texto visível
  ao utilizador (UI, mensagens de validação/erro da API e do WebSocket, dados
  semeados, emails/notificações) deve ser escrito em pt-PT.
- Usar o glossário oficial em `docs/glossario.md` para garantir consistência.
- Não traduzir identificadores técnicos: nomes de código, ficheiros/pastas,
  rotas, campos JSON, valores/nomes de enums, colunas/tabelas BD, nomes de
  eventos Socket.IO, códigos de erro estáveis e variáveis de ambiente.
- O nome e o símbolo monetário são lidos de `currency_name` e
  `currency_symbol` nas definições (valores iniciais: `Coins`); a interface usa
  `CurrencyAmount` e apresenta o singular a partir da definição. Nunca usar
  `DC` ou `Dama Coins`.
