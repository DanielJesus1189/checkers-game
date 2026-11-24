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
A plataforma retém **10 % fixos** em depósitos e levantamentos. A forma exata de aplicar (o que se envia ao gateway, o que se credita/debita na carteira e como a comissão aparece na auditoria) é decisão do grupo: **registá-la** antes de implementar, e garantir que a auditoria reconcilia (valor pago = crédito ao jogador + comissão).

## Boas práticas
- Transação interna criada com estado `pendente`; só passa a `concluída` com 201 do gateway; em falha fica `falhada` sem alterar o saldo.
- Levantamento: reservar/debitar o saldo de forma atómica e reverter se o gateway falhar.
- Mapear 422 do gateway para mensagens úteis ao utilizador; tratar timeouts e 5xx como falha recuperável (sem duplicar o pedido).
- Testar com os exemplos de simulação acima (um teste por tipo e por limite).
- No frontend, mostrar campo de referência adequado ao tipo escolhido e validar antes de submeter.
