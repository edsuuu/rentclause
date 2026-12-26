# API v1

**Congelada e sem cliente oficial.** Ela funciona e tem teste, mas não ganha rota nova: o produto é a web. Quem usar, use sabendo que as telas novas não terão par aqui.

Base: `/api/v1`. Tudo em JSON, menos os PDFs. Dinheiro vai em centavos, em campo terminado em `_cents`. Data é `AAAA-MM-DD`; instante é ISO 8601 em UTC. Os exemplos em `docs/api/examples/` são conferidos com a resposta de verdade por `tests/Feature/Api/ExamplesTest.php`.

Mande `Accept: application/json` e, menos ao entrar, `Authorization: Bearer <token>`.

| Método e caminho | O que faz | Exemplo |
|---|---|---|
| `POST /auth/token` | Entra com `email`, `password`, `device_name` e `platform` (`android` ou `ios`). Responde 201 com o token do aparelho, que só aparece aqui | `auth-token.json` |
| `GET /me` | Quem sou e meus papéis (`landlord`, `tenant`). O papel vem do que a pessoa tem | `me.json` |
| `GET /tenant/next-charge` | A cobrança em aberto que vence primeiro. Sem nenhuma, `data` é nulo | `next-charge.json` |
| `GET /charges` | Cobranças dos meus contratos, 50 por página. `role` diz se sou locador ou locatário em cada uma | `charges.json` |
| `GET /charges/{id}` | Uma cobrança | `charge.json` |
| `POST /charges/{id}/payment` | Abre o pagamento, ou devolve o que já está aberto. Só o locatário | `payment.json` |
| `GET /receipts` | Recibos, 50 por página | `receipts.json` |
| `GET /receipts/{id}/pdf` | Recibo em PDF | |
| `GET /leases` | Contratos. Rascunho só aparece para o locador | `leases.json` |
| `GET /leases/{id}` | Contrato com as cláusulas e as assinaturas da última versão | `lease.json` |
| `GET /leases/{id}/pdf` | PDF assinado. Antes da última assinatura, 404 | |
| `POST /leases/{id}/versions/{número}/signatures` | Assina com `password` e `accepted`. Responde 201 com o contrato | `lease.json` |
| `GET /devices` | Meus aparelhos. `is_current` marca este | `devices.json` |
| `DELETE /devices/{id}` | Tira o acesso do aparelho. Responde 204 | |

## Pagamento que ainda está sendo criado

`POST /charges/{id}/payment` responde 200 com `status: "active"` e o `pix_code`. Se outro pedido está falando com o provedor, responde 202 com `status: "reserved"` e sem código: repita em 3 segundos. Repetir nunca cria outro Pix.

`is_simulated: true` quer dizer que nada é cobrado. Mostre isso junto do QR code.

## Erros

| Status | Quando | Exemplo |
|---|---|---|
| 401 | Sem token, token vencido (90 dias) ou aparelho retirado | `error-unauthenticated.json` |
| 404 | Não existe ou não é seu. A resposta é a mesma | `error-not-found.json` |
| 422 | Dado inválido, com `errors` por campo, ou regra que não deixa, só com `message` | `error-validation.json`, `error-payment.json`, `error-email-not-verified.json` |
| 429 | Mais de 60 pedidos por minuto no aparelho, ou 5 tentativas de entrar por minuto no mesmo e-mail | |
| 503 | O provedor de pagamento não respondeu. Repita: a emissão é retomada, não duplicada | |

`message` já vem em português, pronta para a tela.
