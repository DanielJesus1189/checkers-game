---
name: checkers-phase-workflow
description: "Fluxo de implementação das fases 0 a 15 no projecto rebaseado no Lab 05: uma fase de cada vez, API Laravel/Pest/Pint, frontend Vue, eventos kebab-case Socket.IO, regras hardcoded de Damas portuguesas, contratos, verificações e progresso."
---

# Fluxo por fases

## Base já aplicada

O Lab 05 é a base oficial. A Fase 0 foi adaptada à sua estrutura:

- `api/` vem do Lab 05 e preserva `login`, `logout`, `users/me`, `metadata`,
  Sanctum, Pest, Pint e Boost.
- `websockets/` usa `server.js`, `events/`, `state/` e nomes kebab-case.
- `frontend/` usa a estrutura Lab 05 de páginas/stores, Pinia, shadcn-vue
  e vue-sonner.

O jogo da memória foi removido.

## Ordem

1. Ler `references/phases.md` e `references/defaults.md`.
2. Aplicar a convenção do ficheiro irmão e de `api/AGENTS.md`.
3. Implementar cada fatia vertical completa.
4. Correr o menor Pest test útil e Pint no `api/`.
5. Correr `npm run lint` e `npm run build` no `frontend/`.
6. Correr o teste narrow/linters aplicáveis em `websockets/`.
7. Actualizar `docs/contrato-api.md`, `docs/contrato-eventos.md`,
   `docs/modelo-dados.md` e `docs/progresso.md`.
8. Não fazer commits automaticamente.

## Regras

- Uma fase de cada vez.
- Dinheiro/rank só mudam na API.
- Implementar a única regraset de Damas portuguesas hardcoded em
  `websockets/state/game.js` (com o auxiliar puro `checkers.js`); não criar
  pacote partilhado, abstracção para várias regrasets nem regras no cliente.
- Não editar ficheiros Boost geridos.
- Nunca fixar valores configuráveis no código; usar settings/env.
- Todo o texto novo visível ao utilizador é em **pt-PT**; usar `docs/glossario.md`.
  Não usar nomes de moeda hard-coded nem "Coins"; ler o símbolo/nome das definições.
