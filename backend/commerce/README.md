# Veridit — Commerce Service

Catálogo de pacotes, compra, pagamento e saldo de créditos do Veridit (REQ05–REQ07, D2).

- **API (dev):** http://localhost:8001/api/v1 · **Swagger:** http://localhost:8001/api/documentation
- **Produção local:** http://localhost:8081
- **Especificação, regras de negócio e fases:** [CLAUDE.md](CLAUDE.md)
- **Instalação, Docker e deploy (todos os serviços):** [README da raiz](../../README.md)

## Pagamentos

| Forma | Como funciona |
|---|---|
| `pix` | O próprio Veridit mostra o QR Code e o PIX copia e cola, gerados pela API de pagamentos do Mercado Pago (PSP) |
| `mercadopago` | O comprador paga na página do Mercado Pago (cartão, saldo ou PIX) |
| `simulador` | Só para testes e demonstração: nenhum valor é cobrado |

A confirmação chega pelo webhook assinado `POST /api/v1/webhooks/mercadopago`. Os créditos entram uma
única vez por pedido, mesmo que o aviso chegue repetido. As credenciais ficam em `.env`
(`MERCADOPAGO_*`), nunca no Git.

## E-mail de compra (REQ07)

Pedido pago ou recusado gera um evento no outbox, publicado no [Notification Service](../notification/README.md)
(ADR-010/011), que envia o e-mail "Pagamento confirmado" ou "Pagamento não aprovado" ao comprador. Exige
`NOTIFICATION_URL` e o mesmo `NOTIFICATION_SERVICE_TOKEN` no `.env` dos dois serviços. Se o Notification estiver
fora do ar, a entrega é refeita automaticamente (fila + `outbox:relay` a cada 15 min no container `commerce-scheduler`).

## Compartilhar créditos na organização (ADR-013/014)

A organização (criada no Identity) **não tem saldo próprio**: cada membro compra para a própria carteira e pode
**transferir** créditos para outro membro ativo da mesma organização.

| Método | Rota | Descrição |
|---|---|---|
| POST | `/api/v1/wallet/transfers` | Envia `amount` créditos para `recipient_user_id` em `organization_id`. `Idempotency-Key` evita transferência duplicada. Limite 20/min |
| GET | `/api/v1/wallet/transfers` | Transferências enviadas e recebidas (`direction=enviada\|recebida`, `organization_id`) |

O saldo sai de quem envia e entra em quem recebe na mesma transação; o extrato dos dois mostra o lançamento
(`transferencia_enviada` / `transferencia_recebida`). O vínculo dos dois é confirmado no Identity na hora
(`IDENTITY_SERVICE_TOKEN` igual nos dois serviços): quem foi removido ou teve a organização desativada não
transfere mais (403), mesmo com o JWT ainda válido. Destinatário fora da organização ou saldo insuficiente → 422;
Identity fora do ar → 503 e nada muda.

Quem recebe ganha um e-mail "Você recebeu créditos" (remetente, organização, quantidade e saldo novo): a
transferência grava o evento `commerce.transfer.received` no outbox, na mesma transação, e o relay publica no
Notification. Nome e e-mail do destinatário vêm do Identity, na mesma consulta que confirma o vínculo.

## Dia a dia (comandos na raiz do monorepo)

```bash
docker compose exec commerce-app php artisan test        # testes
docker compose exec commerce-app php artisan migrate     # migrations
docker compose logs -f commerce-app commerce-queue       # logs
```

O `DB_PASSWORD` do `backend/commerce/.env` precisa ser igual a `COMMERCE_DB_PASSWORD` do `.env` da raiz.
