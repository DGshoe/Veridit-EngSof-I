<?php

return [

    // One token per producer service, sent in "X-Service-Token" to
    // POST /api/v1/internal/events. The token identifies the producer: a service
    // can only publish its own event types (commerce.* / identity.* / evidence.*).
    // Empty = that producer is disabled (its calls answer 401).
    'service_tokens' => [
        'commerce' => env('NOTIFICATION_SERVICE_TOKEN'),        // same value as in Commerce's .env
        'identity' => env('NOTIFICATION_IDENTITY_TOKEN'),       // = NOTIFICATION_SERVICE_TOKEN in Identity's .env
        'evidence' => env('NOTIFICATION_EVIDENCE_TOKEN'),       // = NOTIFICATION_SERVICE_TOKEN in Evidence's .env
    ],

    // Base of the only link the e-mails carry (ADR-010: no attachments, no public download links).
    'frontend_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost:5173'), '/'),

    // Retries of one e-mail (ADR-010). After the last one the delivery goes to the
    // DLQ (status "falhou") and can be reprocessed with "php artisan notifications:retry".
    'delivery' => [
        'tries' => (int) env('NOTIFICATION_DELIVERY_TRIES', 5),
        'backoff' => [60, 300, 900, 3600],
    ],

];
