<?php

namespace App\Services;

use Illuminate\Http\Client\Factory as HttpClient;
use Illuminate\Http\Client\Response;

/**
 * Publishes Identity's domain events to the Notification Service
 * (ADR-010/011: POST /api/v1/internal/events). Identity never reads
 * Notification's database (ADR-012).
 */
class NotificationClient
{
    public function __construct(private readonly HttpClient $http) {}

    public function enabled(): bool
    {
        return (string) config('identity.notification.service_token') !== '';
    }

    /**
     * Connection errors are thrown; HTTP errors are returned for the caller to classify.
     *
     * @param  array<string, mixed>  $event  envelope v1
     */
    public function publish(array $event): Response
    {
        return $this->http
            ->baseUrl(config('identity.notification.url'))
            ->timeout(config('identity.notification.timeout'))
            ->acceptJson()
            ->withHeaders(['X-Service-Token' => (string) config('identity.notification.service_token')])
            ->post('/api/v1/internal/events', $event);
    }
}
