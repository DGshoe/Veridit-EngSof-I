# Veridit — Notification Service

Envio dos e-mails do Veridit a partir de eventos dos outros serviços (ADR-010). Hoje: e-mail de compra
aprovada ou recusada (REQ07), publicado pelo Commerce.

- **API (dev):** http://localhost:8002/api/v1 · **Swagger:** http://localhost:8002/api/documentation
- **Produção local:** http://localhost:8082
- **Especificação e regras:** [CLAUDE.md](CLAUDE.md)
- **Instalação, Docker e deploy (todos os serviços):** [README da raiz](../../README.md)

## Como funciona

```
Commerce: pedido pago/recusado
   └─ outbox (mesma transação do crédito)
        └─ job RelayOutboxMessage ── POST /api/v1/internal/events (X-Service-Token) ──▶ Notification
                                                                                       ├─ inbox_events (id do evento = chave: idempotente)
                                                                                       ├─ email_deliveries (status pendente)
                                                                                       └─ fila ─▶ job SendEmail ─▶ SMTP
                                                                                                    ├─ ok: enviado
                                                                                                    └─ 5 falhas: falhou (DLQ)
```

| Garantia | Como |
|---|---|
| Nenhum evento perdido | Outbox no Commerce; inbox, entrega e job gravados na **mesma transação** (fila no banco) |
| Nenhum e-mail duplicado | Evento repetido responde 200 sem criar nova entrega; e-mail já enviado nunca é reenviado |
| Falhas temporárias | 5 tentativas com espera crescente (1 min, 5 min, 15 min, 1 h) |
| Falha definitiva (DLQ) | Entrega fica com status `falhou`; reenvio manual com `notifications:retry` |
| Privacidade (ADR-012) | Banco próprio (`notification`); e-mail mascarado nos logs; o nome e o e-mail do comprador ficam só na entrega |

## Contrato do evento (versão 1)

`POST /api/v1/internal/events`, header `X-Service-Token`:

```json
{
  "event_id": "01a1ec18-69e3-732e-9ffc-9c931416ac4a",
  "type": "commerce.order.paid",
  "version": 1,
  "source": "commerce",
  "occurred_at": "2026-11-23T12:00:00Z",
  "data": {
    "order_id": "…", "user_id": "…", "billing_name": "Maria Souza", "billing_email": "maria@exemplo.com",
    "package_name": "Básico", "credits": 10, "amount_cents": 3000, "payment_method": "pix",
    "balance": 10, "paid_at": "2026-11-23T12:00:00Z"
  }
}
```

| `type` | E-mail | Campos extras em `data` |
|---|---|---|
| `commerce.order.paid` | `compra_aprovada` — "Pagamento confirmado" | `balance`, `paid_at` |
| `commerce.order.failed` | `compra_recusada` — "Pagamento não aprovado" | `failed_at` |

Respostas: **202** recebido e enfileirado · **200** evento já recebido · **401** token inválido · **422** envelope ou dados inválidos.

## Dia a dia (comandos na raiz do monorepo)

```bash
docker compose exec notification-app php artisan test                 # testes
docker compose exec notification-app php artisan migrate              # migrations
docker compose exec notification-app php artisan notifications:retry  # lista os e-mails na DLQ
docker compose exec notification-app php artisan notifications:retry --all   # reenvia todos
docker compose logs -f notification-app notification-queue            # logs
```

## Variáveis de ambiente

| Variável | Uso |
|---|---|
| `DB_PASSWORD` | Igual a `NOTIFICATION_DB_PASSWORD` do `.env` da raiz |
| `NOTIFICATION_SERVICE_TOKEN` | Token que o Commerce envia em `X-Service-Token`; o **mesmo valor** vai no `.env` do Commerce |
| `NOTIFICATION_DELIVERY_TRIES` | Tentativas de envio antes da DLQ (padrão 5) |
| `MAIL_*` | SMTP. Dev e produção local usam o Mailpit (:8025 / :8026) |
| `FRONTEND_URL` | Link do botão do e-mail |

Na produção local, `deploy/setup-production.sh` cria o `.env.production` com token e senhas aleatórios e
copia o token para o Commerce.
