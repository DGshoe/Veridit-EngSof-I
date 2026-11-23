<?php

return [

    // Token other services send in "X-Service-Token" to POST /api/v1/internal/events.
    // Empty = endpoint disabled (every call answers 401).
    'service_token' => env('NOTIFICATION_SERVICE_TOKEN'),

    // Base of the only link the e-mails carry (ADR-010: no attachments, no public download links).
    'frontend_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost:5173'), '/'),

    // Retries of one e-mail (ADR-010). After the last one the delivery goes to the
    // DLQ (status "falhou") and can be reprocessed with "php artisan notifications:retry".
    'delivery' => [
        'tries' => (int) env('NOTIFICATION_DELIVERY_TRIES', 5),
        'backoff' => [60, 300, 900, 3600],
    ],

];
