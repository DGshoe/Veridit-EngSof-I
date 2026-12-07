<?php

/*
|--------------------------------------------------------------------------
| Identity Service settings
|--------------------------------------------------------------------------
| Read through config() (never env() directly), so values keep working
| after "php artisan optimize" caches the configuration in production.
*/

return [

    // Front-end base URL, used in the password reset link (REQ02):
    // {FRONTEND_URL}/redefinir-senha?token=...&email=...
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),

    // Initial administrator, created by AdminSeeder. Never hard-code credentials.
    'admin' => [
        'name' => env('ADMIN_NAME', 'Administrador'),
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
        'cpf' => env('ADMIN_CPF'),
    ],

    // ADR-013 — organizations: how long an invitation stays open.
    'organizations' => [
        'invitation_ttl_days' => (int) env('ORGANIZATION_INVITATION_TTL_DAYS', 7),
    ],

    // Token other services (Commerce, Evidence) send in "X-Service-Token" to call
    // /api/v1/internal/* (membership lookup, ADR-013/014). Empty = internal API off.
    'service_token' => env('IDENTITY_SERVICE_TOKEN'),

    // ADR-010/011: membership events go through the outbox to the Notification
    // Service (POST /api/v1/internal/events), which sends the e-mails.
    'notification' => [
        'url' => rtrim((string) env('NOTIFICATION_URL', 'http://notification-web'), '/'),
        'timeout' => (int) env('NOTIFICATION_TIMEOUT', 5),
        // Same value as NOTIFICATION_IDENTITY_TOKEN in Notification. Empty = events stay pending.
        'service_token' => env('NOTIFICATION_SERVICE_TOKEN'),
    ],

];
