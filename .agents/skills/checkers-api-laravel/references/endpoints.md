# Endpoints da base e extensões

## Já existentes

- `POST /api/register`
- `POST /api/login`
- `POST /api/logout`
- `GET /api/users/me`
- `PUT /api/users/me`
- `POST /api/files/userphoto`
- `PATCH /api/users/{id}/photo-url`
- `GET /api/metadata`
- `GET /api/games` e `GET /api/games/{id}` (públicos, com regras de visibilidade)
- `GET|POST|DELETE /api/users` (administrador) e `GET|PUT|PATCH /api/users/{id}`

As rotas protegidas usam `auth:sanctum` e o middleware `not-blocked`;
operações administrativas exigem `role:admin`. As rotas Lab 05 de escrita de
jogos continuam registadas, mas devolvem `403`: só o WebSocket escreve jogos.

## Fase 1

- perfil público/privado e alteração de password
- bloqueio de utilizadores e revogação de tokens
- middleware/guardas por role e `UserPolicy`

## Fase 2

- `GET /api/settings/public` (público; moeda, câmbio, comissão e, desde a
  Fase 3, `rank_initial`, `rank_k` e `ranked_entry_fee`)
- `GET /api/wallet`
- `GET /api/wallet/transactions?type=&status=&from=&to=&page=&per_page=`
- `POST /api/wallet/deposit` (`throttle:wallet-deposit`, 10/min por utilizador)
- `POST /api/wallet/withdraw` (`throttle:wallet-withdraw`, 5/min por utilizador)

Depósitos e levantamentos aceitam `type`, `reference`, `value` e a chave de
idempotência opcional via campo `idempotency_key` ou cabeçalho
`Idempotency-Key`. Erros do gateway: `422` validação, `503` indisponibilidade
conhecida ou resultado ambíguo (`error_code: payment_outcome_unknown`,
transação `pending`, sem reenvio automático). A mesma chave com payload
diferente devolve `422`; um retry de resultado ambíguo devolve o estado pendente
sem chamar novamente o gateway.

O livro-razão admin filtra e exporta as colunas `amount`, `fee` e `euro_value`.
Pagamentos pendentes aparecem na reconciliação; após confirmação manual no
gateway, o operador pode executar `php artisan payments:reconcile` para
concluir o depósito/levantamento ou reverter o débito.

## Fase 3 - jogos e histórico

- `GET /api/users/me/games?type=&result=&from=&to=&opponent=&page=&per_page=`
  (autenticado; só jogos terminados do próprio utilizador)
- `GET /api/leaderboard` (público; `rank` desc, `wins` desc, `id` asc)
- `GET /api/players/{user}` (público; perfil e registo do jogador)
- `GET /api/internal/auth/verify` com `X-Service-Token` mais token Sanctum
  do jogador
- `POST /api/internal/games` com `X-Service-Token`; idempotente por `uuid`,
  debita a entrada ranked ao começar
- `POST /api/internal/games/{uuid}/finish` com `X-Service-Token`; Elo,
  prémio/reembolso e estatuto numa transação, idempotente
- `POST /api/internal/games/{uuid}/cancel` com `X-Service-Token`; reembolsos
  idempotentes

As rotas internas nunca aceitam apenas um token de jogador. O contrato
completo, payloads e exemplos estão em `docs/contrato-api.md`.

## Fase 14 - torneios em tempo real

- `GET /api/internal/tournament-events?after_id={id}` (service token; feed append-only de eventos `started` e `cancelled`, até 100 por página)
- `GET /api/internal/tournaments/{tournament}/next-matches` (metadata, participantes, seeds, estado de desforra e UUID do jogo ativo)
- `POST /api/internal/tournaments/{tournament}/matches/{match}/game` (associa, de forma idempotente, um jogo `T` público e em curso)
- `POST /api/internal/tournaments/{tournament}/matches/{match}/walkover` (aplica avanço e prémio dentro de transação; retry sem duplicar efeitos)
- `POST /api/internal/games/{uuid}/finish` inclui settlement do bracket, prémios, rank e saldo; a API mantém a autoridade financeira e do torneio.

O contrato completo está em `docs/contrato-api.md`. O feed exige `X-Service-Token`; o coordenador mantém cursor persistente e reconcilia por polling. Falhas definitivas de finish são encaminhadas para dead-letter, não tratadas como settlement concluído.

## Fase 15 e entrega

- deploy, dados de demonstração, relatório e apresentação
