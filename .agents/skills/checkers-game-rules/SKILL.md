---
name: checkers-game-rules
description: "Implementação e testes de uma única regraset hardcoded de Damas portuguesas no servidor WebSocket; sem motor partilhado ou regrasets configuráveis."
---

# Regras das Damas portuguesas

As regras são implementadas directamente no servidor em `websockets/`.
Existe uma única regraset; não criar um pacote partilhado nem abstracções para
seleccionar ou configurar regrasets.

Testar no projecto `websockets/` com `node:test`, sem dependências extra.
Cobrir casas 1-32, movimentos, capturas, quantidade/qualidade, promoção,
empates e estado final nas fases de implementação do jogo.
