---
name: checkers-payment-gateway
description: "Integração com o gateway simulado do Checkers: depósitos, levantamentos, referências MBWAY/PAYPAL/IBAN/MB/VISA, limites, idempotência e reconciliação manual. Comissão inicial 10 %, configurável nas definições."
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

## Comissão
A comissão predefinida é **10 %** (`fee_percent`) e é configurável pelo administrador entre 0 e 99 %. Com `exchange_rate = 10` unidades/€ e a predefinição atual:

- Depósito de `value €`: bruto = `value × exchange_rate`; crédito = `floor(bruto × (100 − fee_percent) / 100)`; comissão = `bruto − crédito`. Exemplo: `10 €` → `90` creditados e `10` de comissão.
- Levantamento de `value €`: bruto = `value × exchange_rate`; débito = `ceil(bruto × 100 / (100 − fee_percent))`; comissão = `débito − bruto`. Exemplos com 10 %: `9 €` → `100` debitados (`10` de comissão); `1 €` → `12` (`2` de comissão).
- O gateway recebe sempre `{type, reference, value}` com o `value` em euros indicado pelo jogador; a comissão é aplicada apenas na carteira e no livro-razão.

## Implementação / boas práticas
- Transação interna criada com estado `pending`; só passa a `completed` com `201` do gateway.
- Depósito: o crédito só entra no saldo após `201`; falha conhecida fica `failed` sem alterar o saldo.
- Levantamento: verificar saldo e debitar atomicamente antes do gateway; falha conhecida cria uma transação `reversal` com comissão `0`.
- Mapear `422` do gateway para `errors` da API (`422`); outros resultados devolvem `503` ao cliente.
- `5xx`, `408`, outras respostas `2xx` e falhas de ligação são ambíguas: não repetir nem reverter; manter `pending` com `failure_reason` e `error_code=payment_outcome_unknown`.
- `4xx` definitivo não-`422` fica `failed`; reverter levantamentos e devolver `error_code=gateway_unavailable`.
- O administrador deteta pendentes pelo filtro `status=pending` no livro-razão. Após verificar o resultado no gateway, usar `php artisan payments:reconcile {transactionId} {completed|failed} --reason=...`. O comando é manual e nunca chama o gateway.
- Usar `Idempotency-Key` (ou campo `idempotency_key`) guardada por utilizador; repetir a chave devolve a transação original.
- Limites API: depósito `10/min`, levantamento `5/min`, por utilizador.
- Testar com os exemplos de simulação acima (um teste por tipo e por limite) com `Http::fake`.
- No frontend, mostrar campo de referência adequado ao tipo escolhido e validar antes de submeter.
