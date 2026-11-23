<?php

namespace App\Services;

use Illuminate\Http\Client\Factory as HttpClient;
use Illuminate\Http\Client\Response;

/**
 * Publishes Commerce's domain events to the Notification Service
 * (ADR-010/011: POST /api/v1/internal/events). Commerce never reads
 * Notification's database and does not know which e-mails exist.
 */
class NotificationClient
{
    public function __construct(private readonly HttpClient $http) {}

    public function enabled(): bool
    {
        return (string) config('commerce.notification.service_token') !== '';
    }

    /**
     * Connection errors are thrown; HTTP errors are returned for the caller to classify.
     *
     * @param  array<string, mixed>  $event  envelope v1
     */
    public function publish(array $event): Response
    {
        return $this->http
            ->baseUrl(config('commerce.notification.url'))
            ->timeout(config('commerce.notification.timeout'))
            ->acceptJson()
            ->withHeaders(['X-Service-Token' => (string) config('commerce.notification.service_token')])
            ->post('/api/v1/internal/events', $event);
    }
}
