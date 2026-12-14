<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * OpenAPI 3 root: info, security schemes, reusable schemas and responses.
 * Operations are documented on the controllers.
 */
#[OA\OpenApi(openapi: '3.0.0')]
#[OA\Info(
    version: '1.0.0',
    title: 'Veridit — Notification Service API',
    description: "Envio dos e-mails do Veridit a partir dos eventos de domínio dos outros serviços (ADR-010: "
        ."REQ07 compra, REQ10/REQ11 captura e gravação concluídas, organizações e créditos recebidos).\n\n"
        ."**Fluxo (ADR-011):** outbox do serviço de origem → `POST /internal/events` → **inbox** (sem duplicar) → "
        ."**fila** com novas tentativas → provedor de e-mail. Falhas definitivas ficam na **DLQ** "
        ."(`php artisan notifications:retry`).\n\n"
        ."Os e-mails não levam anexos nem links públicos de download, apenas o link para entrar no sistema. "
        .'API só para outros serviços do backend (header `X-Service-Token`); o front-end nunca a chama. '
        .'Localmente roda em HTTP; em produção real, HTTPS (ADR-001).',
)]
#[OA\Server(url: '/', description: 'Servidor atual')]
#[OA\SecurityScheme(
    securityScheme: 'serviceToken',
    type: 'apiKey',
    in: 'header',
    name: 'X-Service-Token',
    description: 'Token do serviço produtor (Commerce: NOTIFICATION_SERVICE_TOKEN; Identity: NOTIFICATION_IDENTITY_TOKEN; Evidence: NOTIFICATION_EVIDENCE_TOKEN). Cada produtor só publica os próprios tipos de evento. Nunca para o front-end.',
)]
#[OA\Tag(name: 'Saúde', description: 'Disponibilidade da API')]
#[OA\Tag(name: 'Interno', description: 'Eventos de domínio publicados pelos outros serviços')]

// ---- Schemas -------------------------------------------------------------

#[OA\Schema(
    schema: 'DomainEvent',
    description: 'Envelope v1 de um evento de domínio. `data` depende do `type`.',
    required: ['event_id', 'type', 'version', 'source', 'occurred_at', 'data'],
    properties: [
        new OA\Property(property: 'event_id', type: 'string', maxLength: 100, description: 'Id do evento no outbox de origem (chave do inbox)', example: '01a1ea0c-5f3e-7d21-9a52-0b5f7c1d2e3f'),
        new OA\Property(property: 'type', type: 'string', enum: [
            'commerce.order.paid', 'commerce.order.failed', 'commerce.transfer.received',
            'identity.organization.invitation_created', 'identity.organization.member_added',
            'identity.organization.member_role_changed', 'identity.organization.member_removed',
            'evidence.capture.completed', 'evidence.capture.failed',
        ], example: 'commerce.order.paid'),
        new OA\Property(property: 'version', type: 'integer', enum: [1], example: 1),
        new OA\Property(property: 'source', type: 'string', example: 'commerce'),
        new OA\Property(property: 'occurred_at', type: 'string', format: 'date-time', example: '2026-11-17T15:04:00+00:00'),
        new OA\Property(property: 'data', description: 'Exemplo de compra: commerce.order.paid exige `balance` e `paid_at`; commerce.order.failed exige `failed_at`. '
            .'commerce.transfer.received traz `transfer_id`, `organization_id`, `organization_name`, `user_id`, `recipient_name`, '
            .'`recipient_email`, `sender_name`, `amount`, `balance`, `transferred_at`. '
            .'evidence.capture.* traz `capture_id`, `user_id`, `recipient_name`, `recipient_email`, `title`, `url`, `capture_type` '
            .'(imagem|video) e, conforme o tipo, `sha256` + `completed_at` ou `credits_refunded` + `failed_at`. Campos de cada tipo: README do serviço.', properties: [
            new OA\Property(property: 'order_id', type: 'string', format: 'uuid'),
            new OA\Property(property: 'user_id', type: 'string', format: 'uuid'),
            new OA\Property(property: 'billing_name', type: 'string', example: 'Maria Souza'),
            new OA\Property(property: 'billing_email', type: 'string', format: 'email', example: 'maria@exemplo.com'),
            new OA\Property(property: 'package_name', type: 'string', example: 'Médio'),
            new OA\Property(property: 'credits', type: 'integer', example: 25),
            new OA\Property(property: 'amount_cents', type: 'integer', example: 6500),
            new OA\Property(property: 'payment_method', type: 'string', enum: ['pix', 'mercadopago', 'simulador'], example: 'pix'),
            new OA\Property(property: 'balance', type: 'integer', example: 35),
            new OA\Property(property: 'paid_at', type: 'string', format: 'date-time'),
            new OA\Property(property: 'failed_at', type: 'string', format: 'date-time'),
        ], type: 'object'),
    ],
)]
#[OA\Schema(
    schema: 'EventAccepted',
    required: ['data', 'message'],
    properties: [
        new OA\Property(property: 'data', properties: [
            new OA\Property(property: 'event_id', type: 'string', example: '01a1ea0c-5f3e-7d21-9a52-0b5f7c1d2e3f'),
            new OA\Property(property: 'type', type: 'string', example: 'commerce.order.paid'),
            new OA\Property(property: 'deliveries', type: 'array', items: new OA\Items(properties: [
                new OA\Property(property: 'id', type: 'string', format: 'uuid'),
                new OA\Property(property: 'template', type: 'string', enum: [
                    'compra_aprovada', 'compra_recusada', 'creditos_recebidos', 'convite_organizacao',
                    'membro_adicionado', 'cargo_alterado', 'membro_removido', 'captura_concluida', 'captura_falhou',
                ], example: 'compra_aprovada'),
                new OA\Property(property: 'status', type: 'string', enum: ['pendente', 'enviado', 'falhou'], example: 'pendente'),
            ], type: 'object')),
        ], type: 'object'),
        new OA\Property(property: 'message', type: 'string', example: 'Evento recebido; e-mail enfileirado para envio.'),
    ],
)]
#[OA\Schema(
    schema: 'ValidationError',
    required: ['message', 'errors'],
    properties: [
        new OA\Property(property: 'message', type: 'string', example: 'Os dados enviados são inválidos.'),
        new OA\Property(
            property: 'errors',
            type: 'object',
            description: 'Mensagens por campo',
            additionalProperties: new OA\AdditionalProperties(type: 'array', items: new OA\Items(type: 'string')),
            example: ['type' => ['Tipo de evento não suportado. Use: commerce.order.paid, commerce.order.failed.']],
        ),
    ],
)]
#[OA\Schema(
    schema: 'Error',
    required: ['message'],
    properties: [new OA\Property(property: 'message', type: 'string', example: 'Não autenticado.')],
)]

// ---- Reusable responses ----------------------------------------------------

#[OA\Response(
    response: 'Unauthorized',
    description: 'Token de serviço ausente ou inválido.',
    content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'Não autenticado.']),
)]
#[OA\Response(
    response: 'ValidationFailed',
    description: 'Evento inválido, de tipo ou versão não suportados.',
    content: new OA\JsonContent(ref: '#/components/schemas/ValidationError'),
)]
final class ApiSpec {}
