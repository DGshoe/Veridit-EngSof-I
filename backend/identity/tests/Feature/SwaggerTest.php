<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class SwaggerTest extends TestCase
{
    public function test_openapi_documents_every_endpoint_with_bearer_auth(): void
    {
        Artisan::call('l5-swagger:generate');
        $spec = json_decode(file_get_contents(storage_path('api-docs/api-docs.json')), true);

        $this->assertSame(
            ['type' => 'http', 'description' => 'Access token JWT obtido em /api/v1/auth/login.', 'bearerFormat' => 'JWT', 'scheme' => 'bearer'],
            $spec['components']['securitySchemes']['bearerAuth'],
        );
        $this->assertSame('X-Service-Token', $spec['components']['securitySchemes']['serviceToken']['name']);
        foreach (['User', 'TokenResponse', 'ValidationError', 'Error', 'Organization', 'Member', 'Invitation'] as $schema) {
            $this->assertArrayHasKey($schema, $spec['components']['schemas']);
        }

        $protected = [
            'post /api/v1/auth/logout', 'post /api/v1/auth/refresh',
            'get /api/v1/me', 'get /api/v1/users', 'get /api/v1/users/{id}',
            // ADR-013
            'get /api/v1/organizations', 'post /api/v1/organizations',
            'get /api/v1/organizations/{id}', 'patch /api/v1/organizations/{id}', 'delete /api/v1/organizations/{id}',
            'post /api/v1/organizations/{id}/transfer-ownership',
            'get /api/v1/organizations/{id}/members',
            'patch /api/v1/organizations/{id}/members/{userId}', 'delete /api/v1/organizations/{id}/members/{userId}',
            'get /api/v1/organizations/{id}/invitations', 'post /api/v1/organizations/{id}/invitations',
            'delete /api/v1/organizations/{id}/invitations/{invitationId}',
            'get /api/v1/me/invitations',
            'post /api/v1/invitations/{invitationId}/accept', 'post /api/v1/invitations/{invitationId}/decline',
        ];

        $this->assertSame(
            [['serviceToken' => []]],
            $spec['paths']['/api/v1/internal/organizations/{id}/members/{userId}']['get']['security'] ?? null,
        );
        $public = [
            'get /api/v1/health', 'post /api/v1/auth/register', 'post /api/v1/auth/login',
            'post /api/v1/auth/forgot-password', 'post /api/v1/auth/reset-password',
        ];

        foreach ([...$protected, ...$public] as $endpoint) {
            [$method, $path] = explode(' ', $endpoint);
            $this->assertArrayHasKey($method, $spec['paths'][$path] ?? [], "Endpoint não documentado: {$endpoint}");

            $security = $spec['paths'][$path][$method]['security'] ?? null;
            in_array($endpoint, $protected, true)
                ? $this->assertSame([['bearerAuth' => []]], $security, "{$endpoint} deveria exigir bearerAuth")
                : $this->assertNull($security, "{$endpoint} deveria ser público");
        }
    }

    public function test_documentation_page_is_available(): void
    {
        Artisan::call('l5-swagger:generate');

        $this->get('/api/documentation')->assertOk()->assertSee('swagger-ui', false);
    }
}
