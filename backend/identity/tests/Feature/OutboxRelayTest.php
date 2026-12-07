<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\OutboxMessage;
use App\Models\User;
use App\Services\OrganizationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** ADR-011 — membership events reach Notification through the outbox. */
class OutboxRelayTest extends TestCase
{
    use RefreshDatabase;

    private function inviteSomeone(): void
    {
        $owner = User::factory()->create();
        $org = app(OrganizationService::class)->create($owner, 'Souza & Lima', '11222333000181');
        app(OrganizationService::class)->invite($org, $owner, User::factory()->create(['email' => 'joao@exemplo.com'])->email, OrganizationRole::Member);
    }

    public function test_event_is_published_with_envelope_v1_and_service_token(): void
    {
        config(['identity.notification.service_token' => 'token-identity-notification']);
        Http::fake(['notification.test/*' => Http::response(['message' => 'ok'], 202)]);

        $this->inviteSomeone(); // the queue is "sync" in tests: relayed after commit

        $message = OutboxMessage::query()->sole();
        $this->assertNotNull($message->published_at);

        Http::assertSent(function (Request $request) use ($message) {
            return $request->url() === 'http://notification.test/api/v1/internal/events'
                && $request->header('X-Service-Token') === ['token-identity-notification']
                && $request['event_id'] === $message->id
                && $request['type'] === 'identity.organization.invitation_created'
                && $request['version'] === 1
                && $request['source'] === 'identity'
                && $request['data']['recipient_email'] === 'joao@exemplo.com';
        });
    }

    public function test_without_token_events_stay_pending(): void
    {
        Http::fake();

        $this->inviteSomeone();

        $this->assertNull(OutboxMessage::query()->sole()->published_at);
        Http::assertNothingSent();
        $this->artisan('outbox:relay')->expectsOutputToContain('NOTIFICATION_SERVICE_TOKEN não configurado')->assertSuccessful();
    }

    public function test_notification_offline_keeps_event_pending_and_sweep_retries(): void
    {
        config(['identity.notification.service_token' => 'token-identity-notification']);
        Http::fake(['notification.test/*' => Http::sequence()->push([], 503)->push([], 503)->push(['message' => 'ok'], 202)]);

        try {
            $this->inviteSomeone();
        } catch (\RuntimeException) {
            // sync queue surfaces the temporary failure; a real worker retries with backoff
        }

        $message = OutboxMessage::query()->sole();
        $this->assertNull($message->published_at);
        $this->assertSame('Notification respondeu HTTP 503', $message->last_error);

        $this->travel(11)->minutes();
        try {
            $this->artisan('outbox:relay');
        } catch (\RuntimeException) {
        }
        $this->artisan('outbox:relay')->assertSuccessful();

        $this->assertNotNull($message->refresh()->published_at);
    }

    public function test_permanent_refusal_is_discarded(): void
    {
        config(['identity.notification.service_token' => 'token-identity-notification']);
        Http::fake(['notification.test/*' => Http::response(['message' => 'Tipo de evento não suportado.'], 422)]);

        $this->inviteSomeone();

        $message = OutboxMessage::query()->sole();
        $this->assertNotNull($message->published_at);
        $this->assertSame('descartado: HTTP 422', $message->last_error);
    }
}
