<?php

use App\Support\PemKey;

return [

    /*
    | D2 — packages (credits decided by the team; prices from the team's design,
    | overridable per environment). Prices in cents (BRL).
    */
    'packages' => array_filter([
        'basico' => ['name' => 'Básico', 'credits' => 10, 'price_cents' => (int) env('PACKAGE_BASICO_PRICE_CENTS', 3000)],
        'medio' => ['name' => 'Médio', 'credits' => 25, 'price_cents' => (int) env('PACKAGE_MEDIO_PRICE_CENTS', 6500)],
        'premium' => ['name' => 'Premium', 'credits' => 50, 'price_cents' => (int) env('PACKAGE_PREMIUM_PRICE_CENTS', 12000)],

        // Not part of D2: low-price package to validate real payments end to end
        // (PIX / Mercado Pago with production credentials). Off unless enabled.
        'teste' => filter_var(env('PACKAGE_TESTE_ENABLED', false), FILTER_VALIDATE_BOOL)
            ? ['name' => 'Teste', 'credits' => 1, 'price_cents' => (int) env('PACKAGE_TESTE_PRICE_CENTS', 100)]
            : null,
    ]),

    // Credits consumed by each capture type (team decision). Credits never expire.
    'capture_costs' => [
        'imagem' => 1,
        'video' => 2,
    ],

    'identity' => [
        // Internal URL of the Identity API (billing data: GET /api/v1/me).
        'url' => rtrim((string) env('IDENTITY_URL', 'http://web'), '/'),
        'timeout' => (int) env('IDENTITY_TIMEOUT', 5),

        // ADR-001: Identity's PUBLIC key only. Commerce can verify tokens, never issue them.
        'jwt_public_key' => PemKey::fromEnv(env('IDENTITY_JWT_PUBLIC_KEY')),
        'jwt_leeway' => (int) env('IDENTITY_JWT_LEEWAY', 0),

        // ADR-013/014: token for Identity's internal API (current membership and
        // role of a user in an organization). Same value as IDENTITY_SERVICE_TOKEN
        // in Identity. Empty = credit transfers between members are unavailable (503).
        'service_token' => env('IDENTITY_SERVICE_TOKEN'),
    ],

    // ADR-010/011: the outbox publishes domain events to the Notification Service
    // (POST /api/v1/internal/events), which sends the e-mails (REQ07).
    'notification' => [
        'url' => rtrim((string) env('NOTIFICATION_URL', 'http://notification-web'), '/'),
        'timeout' => (int) env('NOTIFICATION_TIMEOUT', 5),
        // Same value as NOTIFICATION_SERVICE_TOKEN in Notification. Empty = outbox
        // events stay pending (not delivered) until it is configured.
        'service_token' => env('NOTIFICATION_SERVICE_TOKEN'),
    ],

    // Token used by other services (Evidence) to call /internal/* endpoints.
    'service_token' => env('COMMERCE_SERVICE_TOKEN'),

    'payments' => [
        'simulator' => [
            // T06 "Simular confirmação / Simular falha". Never enable in real production.
            'enabled' => (bool) env('PAYMENTS_SIMULATOR_ENABLED', false),
            'webhook_secret' => env('PAYMENTS_SIMULATOR_WEBHOOK_SECRET'),
        ],

        // ADR-006 — Mercado Pago Checkout Pro (card, balance and PIX on MP's page).
        // Available only when access token, webhook secret and public notification URL are set.
        'mercadopago' => [
            'access_token' => env('MERCADOPAGO_ACCESS_TOKEN'),
            'public_key' => env('MERCADOPAGO_PUBLIC_KEY'),
            'webhook_secret' => env('MERCADOPAGO_WEBHOOK_SECRET'),
            // PUBLIC https URL that reaches this API (ngrok / Cloudflare Tunnel in local tests)
            'notification_url' => env('MERCADOPAGO_NOTIFICATION_URL'),
            // Front-end page the buyer returns to after paying (optional)
            'back_url' => env('MERCADOPAGO_BACK_URL'),
            'api_url' => env('MERCADOPAGO_API_URL', 'https://api.mercadopago.com'),
            'timeout' => (int) env('MERCADOPAGO_TIMEOUT', 10),
            // PIX with the QR Code shown by Veridit itself (payment_method "pix"). The MP account needs a PIX key.
            'pix_enabled' => (bool) env('MERCADOPAGO_PIX_ENABLED', true),
            // How long the QR Code stays payable (Mercado Pago accepts 30 min to 30 days)
            'pix_expiration_minutes' => (int) env('MERCADOPAGO_PIX_EXPIRATION_MINUTES', 30),
        ],
    ],

];
