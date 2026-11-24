# Progresso do projeto

Atualizado a cada tarefa. Uma fase só fecha quando todos os critérios de conclusão estão cumpridos.

## Fase 00 — Fundações e decisões

- [x] Definir nome da moeda virtual e taxa de câmbio
- [x] Definir fórmula do rank e rank inicial
- [x] Definir valores de entrada dos jogos ranked e esquema de prémios
- [x] Definir formato dos torneios (jogadores, bracket, prémios por fase)
- [x] Desenhar o modelo de dados (`docs/modelo-dados.md`)
- [x] Definir o contrato da API (`docs/contrato-api.md`)
- [x] Definir o contrato de eventos Socket.IO (`docs/contrato-eventos.md`)
- [x] Registar decisões e justificações (`docs/decisoes.md`)
- [x] Criar estrutura base a partir do Lab 05: Laravel, Vue e Node + Socket.IO
- [x] Configurar SQLite em WAL, Sanctum, CORS, gateway, `SERVICE_TOKEN`
- [x] Configurar dependências `file:../packages/checkers-engine`
- [x] Frontend preparado para verificar a API e o servidor WebSocket
- [ ] Confirmar com o professor qualquer substituição de tecnologia
- [ ] Primeiro deploy vazio na ESTG (assim que houver acesso)

**Critérios de conclusão**
- [x] Existe um diagrama de dados e uma lista de endpoints
- [x] Os 3 projetos arrancam localmente
- [x] Decisões registadas em `docs/decisoes.md`

### Migração para Lab 05 (24/11/2026)

- [x] API rebaseada no Lab 05
- [x] Endpoints `login`, `logout`, `users/me`, `metadata` preservados
- [x] Rotas `games` e `users` protegidas por Sanctum
- [x] Esquema `games` convertido para Checkers com enums literais
- [x] Frontend rebaseado no Lab 05 e páginas de memória removidas
- [x] WebSocket reestruturado em `server.js`, `events/`, `state/`
- [x] Laravel: `migrate:fresh --seed` e suite completa passam
- [x] Pint: código PHP limpo
- [x] WebSocket: lint e testes passam; token válido junta-se e token inválido recebe `auth-error`
- [x] Frontend: lint e build passam
- [x] API metadata, CORS, login, `/users/me` e tokens Sanctum verificados
- [x] Frontend: login via browser, sessão restaurada após reload e logout verificados

### Tarefas manuais pendentes

- [ ] **Confirmar com o professor** que a stack (Laravel + SQLite, Node + Socket.IO, Vue 3) e o gateway de pagamentos não são substituições que exijam aprovação escrita. Não bloqueia as fases seguintes; fazer antes da entrega.
- [ ] **Primeiro deploy vazio na ESTG** quando o acesso estiver disponível: API, servidor WebSocket e build do frontend, apenas com a rota de saúde. Registar URLs e processo em `docs/deploy.md` (a criar na Fase 15).

## Fases seguintes

**Estado parcial pós-migração**

- [~] Fase 01 — API: login/logout/users/me/Sanctum já existem; falta register,
  perfis completos, password, policies e testes finais.
- [~] Fase 03 — API: tabela games Lab 05 já convertida para Checkers; falta
  fecho interno, rank/prémios, histórico e idempotência.
- [~] Fase 10 — WebSockets: estrutura, ligação, join validado, lobby pattern
  e handlers thin estão preparados; falta o lobby real e o motor.

- [ ] Fase 01 — API: autenticação e utilizadores
- [ ] Fase 02 — API: carteira e pagamentos
- [ ] Fase 03 — API: jogos e histórico
- [ ] Fase 04 — API: torneios
- [ ] Fase 05 — API: administração
- [ ] Fase 06 — Frontend: base, autenticação e carteira
- [ ] Fase 07 — Frontend: histórico, ranking e torneios
- [ ] Fase 08 — Frontend: painel de administração
- [ ] Fase 09 — Motor de regras do jogo
- [ ] Fase 10 — WebSockets: jogo casual
- [ ] Fase 11 — WebSockets: ranked e integração com a API
- [ ] Fase 12 — Espectadores
- [ ] Fase 13 — Jogo contra bot
- [ ] Fase 14 — Torneios em tempo real
- [ ] Fase 15 — Fecho: dados, deploy, relatório e apresentação
