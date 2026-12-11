---
name: checkers-payment-gateway
description: "Integração com o gateway de pagamentos simulado (https://dad-payments-api.vercel.app) do projeto Checkers: endpoints, payload, regras de validação por tipo (MBWAY, PAYPAL, IBAN, MB, VISA), regras de simulação de erro, limites, e comissão de 10 %. Usar sempre que o trabalho envolver depósitos, levantamentos, referências de pagamento, carteira ou tratamento de erros 422 do gateway. Payment gateway integration (Annex A)."
---

# Gateway de pagamentos (Anexo A)

Serviço **simulado** (não há dinheiro real): `https://dad-payments-api.vercel.app`. Guardar o URL em configuração/`.env`, não no código.

## Endpoints
- `POST /api/payments`: dinheiro vai da conta indicada **para a plataforma** (depósito do jogador).
- `POST /api/withdraws`: dinheiro vai **da plataforma** para a conta indicada (levantamento do jogador).

Payload (igual nos dois):
```json
{ "type": "MB", "reference": "45634-123456789", "value": 3 }
```
Respostas: **201** sucesso; **422** pedido inválido (com detalhes); outros códigos HTTP e timeouts podem ocorrer e têm de ser tratados.

Nota de verificação (25/11/2026): um smoke test real ao URL publicado devolveu
`404 Cannot POST /api/payments` (e o mesmo para `/api/withdraws`). Manter os
caminhos do contrato e tratar esse código como indisponível (`503` na API);
os testes com `Http::fake` cobrem os fluxos esperados.

## Validação (o gateway valida, a plataforma TAMBÉM tem de validar antes de chamar)
| type | reference |
|---|---|
| `MBWAY` | 9 dígitos a começar por 9 (ex.: 915785345) |
| `PAYPAL` | email válido |
| `IBAN` | 2 letras + 23 dígitos (ex.: PT50123456781234567812349) |
| `MB` | 5 dígitos (entidade), hífen, 9 dígitos (ex.: 45634-123456789) |
| `VISA` | 16 dígitos a começar por 4 |

`value`: inteiro de **1 a 99** (3 é válido, 3.01 não é). `type`, `reference` e `value` são obrigatórios.

## Regras de simulação (não pré-validáveis; servem para testar tratamento de erros)
Referências inválidas (conta inexistente): MBWAY começa por `90`; PAYPAL email começa por `xx`; IBAN começa por `XX`; MB entidade começa por `9`; VISA começa por `40`.
Fundos insuficientes (débitos acima do limite falham): MBWAY 5 €, PAYPAL 10 €, IBAN 50 €, MB 20 €, VISA 30 €.

## Comissão (decisão implementada na Fase 2)
A plataforma retém **10 % fixos** em depósitos e levantamentos. Com `exchange_rate = 10` Coins/€:

- Depósito de `value €`: bruto = `value × exchange_rate`; crédito = `floor(bruto × 90 / 100)`; comissão = `bruto − crédito`. Exemplo: `10 €` → `90 Coins` creditados e `10 Coins` de comissão.
- Levantamento de `value €`: bruto = `value × exchange_rate`; débito = `ceil(bruto × 100 / 90)`; comissão = `débito − bruto`. Exemplos: `9 €` → `100 Coins` debitados (`10 Coins` comissão); `1 €` → `12 Coins` (`2 Coins` comissão).
- O gateway recebe sempre `{type, reference, value}` com o `value` em euros indicado pelo jogador; a comissão é aplicada apenas na carteira e no livro-razão.

## Implementação / boas práticas
- Transação interna criada com estado `pending`; só passa a `completed` com `201` do gateway.
- Depósito: o crédito só entra no saldo após `201`; falha conhecida fica `failed` sem alterar o saldo.
- Levantamento: verificar saldo e debitar atomicamente antes do gateway; falha conhecida cria uma transação `reversal` com comissão `0`.
- Mapear `422` do gateway para `errors` da API (`422`); outros códigos e timeouts devolvem `503` ao cliente.
- Timeout não tem reenvio automático: a transação fica `pending` com `failure_reason` para reconciliação manual.
- Usar `Idempotency-Key` (ou campo `idempotency_key`) guardada por utilizador; repetir a chave devolve a transação original.
- Limites API: depósito `10/min`, levantamento `5/min`, por utilizador.
- Testar com os exemplos de simulação acima (um teste por tipo e por limite) com `Http::fake`.
- No frontend, mostrar campo de referência adequado ao tipo escolhido e validar antes de submeter.
