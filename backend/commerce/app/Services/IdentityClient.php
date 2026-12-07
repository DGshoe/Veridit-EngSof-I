<?php

namespace App\Services;

use App\Auth\IdentityUser;
use App\Exceptions\IdentityUnavailableException;
use Illuminate\Http\Client\Factory as HttpClient;
use Throwable;

/**
 * REST call to Identity (ADR-011: interactive operations use REST). Commerce
 * never reads Identity's database (ADR-012).
 */
class IdentityClient
{
    public function __construct(private readonly HttpClient $http) {}

    /**
     * Billing data for T05: only what the user already registered.
     * The CPF arrives (and is stored) already masked.
     *
     * @return array{name: string, email: string, cpf_masked: ?string}
     */
    public function billingDataFor(IdentityUser $user): array
    {
        try {
            $response = $this->http
                ->baseUrl(config('commerce.identity.url'))
                ->timeout(config('commerce.identity.timeout'))
                ->acceptJson()
                ->withToken($user->token())
                ->get('/api/v1/me');
        } catch (Throwable $e) {
            throw new IdentityUnavailableException($e::class);
        }

        if (! $response->successful()) {
            throw new IdentityUnavailableException('HTTP '.$response->status());
        }

        $data = $response->json('data');

        if (! is_array($data) || ($data['id'] ?? null) !== $user->id || empty($data['name']) || empty($data['email'])) {
            throw new IdentityUnavailableException('resposta inesperada');
        }

        return [
            'name' => (string) $data['name'],
            'email' => (string) $data['email'],
            'cpf_masked' => isset($data['cpf']) ? (string) $data['cpf'] : null,
        ];
    }

    /**
     * ADR-013/014 — CURRENT membership of a user in an organization (the role
     * in the JWT may be minutes old). Null when there is no active membership
     * or the organization is deactivated.
     *
     * @return array{organization_id: string, organization_name: string, role: string, name: string, email: string}|null
     *
     * @throws IdentityUnavailableException
     */
    public function membership(string $organizationId, string $userId): ?array
    {
        $token = (string) config('commerce.identity.service_token');
        if ($token === '') {
            throw IdentityUnavailableException::forMembership('IDENTITY_SERVICE_TOKEN não configurado');
        }

        try {
            $response = $this->http
                ->baseUrl(config('commerce.identity.url'))
                ->timeout(config('commerce.identity.timeout'))
                ->acceptJson()
                ->withHeaders(['X-Service-Token' => $token])
                ->get('/api/v1/internal/organizations/'.rawurlencode($organizationId).'/members/'.rawurlencode($userId));
        } catch (Throwable $e) {
            throw IdentityUnavailableException::forMembership($e::class);
        }

        if ($response->status() === 404) {
            return null;
        }

        $data = $response->json('data');

        if (! $response->successful() || ! is_array($data)
            || ($data['organization']['id'] ?? null) !== $organizationId || ($data['user_id'] ?? null) !== $userId
            || empty($data['role']) || ($data['organization']['status'] ?? null) !== 'ativa'
            || empty($data['user']['name']) || empty($data['user']['email'])) {
            throw IdentityUnavailableException::forMembership($response->successful() ? 'resposta inesperada' : 'HTTP '.$response->status());
        }

        return [
            'organization_id' => $organizationId,
            'organization_name' => (string) $data['organization']['name'],
            'role' => (string) $data['role'],
            'name' => (string) $data['user']['name'],
            'email' => (string) $data['user']['email'],
        ];
    }
}
