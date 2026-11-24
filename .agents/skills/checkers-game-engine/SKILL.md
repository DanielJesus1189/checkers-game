---
name: checkers-game-engine
description: "Motor ESM das Damas portuguesas em packages/checkers-engine, consumido por websockets/ e frontend/ via file dependencies e testado com node:test."
---

# Motor de regras

O motor fica em `packages/checkers-engine/`.

Consumidores:

- `websockets/package.json`: `"@checkers/engine": "file:../packages/checkers-engine"`
- `frontend/package.json`: `"@checkers/engine": "file:../packages/checkers-engine"`

Sem React/Vue/Socket.IO/API/BD; estado serializável e funções puras.
Usar `node --test` ou `node:test`, sem dependências extra.
Implementar e testar casas 1-32, movimentos, capturas, quantidade/qualidade,
promoção, empates e estado final nas Fases 9/10.
