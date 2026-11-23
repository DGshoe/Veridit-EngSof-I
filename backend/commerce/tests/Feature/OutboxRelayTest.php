<?php

namespace Tests\Feature;

use App\Jobs\RelayOutboxMessage;
use App\Models\Order;
use App\Models\OutboxMessage;
use App\Services\OutboxRelay;
use Database\Seeders\PackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * REQ07 / ADR-010 / ADR-011: paid and failed orders are published from the
 * outbox to the Notification Service, which sends the e-mail.
 */
class OutboxRelayTest extends TestCase
{
    use RefreshDatabase;

    private const EVENTS_URL = 'notification.test/api/v1/internal/events';

    private string $userId;

    private int $notificationStatus = 202;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PackageSeeder::class);
        $this->userId = (string) Str::uuid();
        config(['commerce.notification.service_token' => 'token-do-notification']);

        Http::fake([
            'identity.test/api/v1/me' => Http::response(['data' => [
                'id' => $this->userId, 'name' => 'Maria Souza', 'email' => 'maria@exemplo.com', 'cpf' => '***.982.247-**',
            ]]),
            self::EVENTS_URL => fn () => Http::response(['data' => []], $this->notificationStatus),
        ]);
    }

    /** Pays (or refuses) an order through the simulator; the relay job is only queued. */
    private function settledOrder(string $outcome = 'aprovado'): OutboxMessage
    {
        Queue::fake([RelayOutboxMessage::class]);

        $id = $this->postJson('/api/v1/orders', ['package' => 'medio', 'payment_method' => 'simulador'], $this->asUser($this->userId))
            ->assertCreated()->json('data.id');
        $this->postJson("/api/v1/orders/{$id}/simulate", ['outcome' => $outcome], $this->asUser($this->userId))->assertOk();

        $message = OutboxMessage::query()->sole();
        Queue::assertPushed(RelayOutboxMessage::class, fn ($job) => $job->messageId === $message->id);

        return $message;
    }

    private function relay(OutboxMessage $message): void
    {
        (new RelayOutboxMessage($message->id))->handle(app(OutboxRelay::class));
    }

    private function publishedEvents(): array
    {
        return Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/internal/events'))->all();
    }

    public function test_paid_order_is_published_to_notification(): void
    {
        $message = $this->settledOrder();
        $order = Order::query()->sole();

        $this->relay($message);

        Http::assertSent(function (Request $request) use ($message, $order) {
            if (! str_ends_with($request->url(), '/api/v1/internal/events')) {
                return false;
            }
            $data = $request['data'];

            return $request->hasHeader('X-Service-Token', 'token-do-notification')
                && $request['event_id'] === $message->id
                && $request['type'] === 'commerce.order.paid'
                && $request['version'] === 1
                && $request['source'] === 'commerce'
                && isset($request['occurred_at'])
                && $data['order_id'] === $order->id
                && $data['user_id'] === $this->userId
                && $data['billing_name'] === 'Maria Souza'
                && $data['billing_email'] === 'maria@exemplo.com'
                && $data['package_name'] === 'Médio'
                && $data['credits'] === 25 && $data['amount_cents'] === 6500 && $data['balance'] === 25
                && $data['payment_method'] === 'simulador'
                && isset($data['paid_at'])
                && ! isset($data['cpf'], $data['billing_cpf_masked'], $data['event_id'], $data['type']);
        });

        $message->refresh();
        $this->assertNotNull($message->published_at);
        $this->assertSame(1, $message->attempts);
        $this->assertNull($message->last_error);
    }

    public function test_failed_order_is_published_too(): void
    {
        $message = $this->settledOrder('recusado');

        $this->relay($message);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/internal/events')
            && $r['type'] === 'commerce.order.failed' && isset($r['data']['failed_at']) && ! isset($r['data']['balance']));
        $this->assertNotNull($message->refresh()->published_at);
    }

    public function test_notification_offline_keeps_the_event_pending_for_retry(): void
    {
        $message = $this->settledOrder();
        $this->notificationStatus = 503;

        try {
            $this->relay($message);
            $this->fail('A falha temporária deveria ser lançada para a fila tentar de novo.');
        } catch (RuntimeException) {
        }

        $message->refresh();
        $this->assertNull($message->published_at);
        $this->assertSame('Notification respondeu HTTP 503', $message->last_error);

        // Notification back: the retry delivers it
        $this->notificationStatus = 202;
        $this->relay($message);
        $this->assertNotNull($message->refresh()->published_at);
        $this->assertSame(2, $message->attempts);
    }

    public function test_permanent_rejection_is_not_retried(): void
    {
        $message = $this->settledOrder();
        $this->notificationStatus = 422; // event type or contract version not supported

        $this->relay($message);

        $message->refresh();
        $this->assertNotNull($message->published_at);
        $this->assertSame('descartado: HTTP 422', $message->last_error);
    }

    public function test_already_delivered_event_is_not_sent_again(): void
    {
        $message = $this->settledOrder();

        $this->relay($message);
        $this->relay($message);

        $this->assertCount(1, $this->publishedEvents());
    }

    public function test_without_service_token_events_stay_pending(): void
    {
        $message = $this->settledOrder();
        config(['commerce.notification.service_token' => '']);

        $this->relay($message);

        $this->assertCount(0, $this->publishedEvents());
        $message->refresh();
        $this->assertNull($message->published_at);
        $this->assertSame(0, $message->attempts);
    }

    public function test_sweep_requeues_old_pending_events(): void
    {
        $message = $this->settledOrder();
        Queue::fake([RelayOutboxMessage::class]); // reset the record of pushed jobs

        $this->artisan('outbox:relay')->expectsOutputToContain('0 evento(s)')->assertSuccessful();
        Queue::assertNothingPushed();

        $message->forceFill(['occurred_at' => now()->subHour()])->save();
        $this->artisan('outbox:relay')->expectsOutputToContain('1 evento(s)')->assertSuccessful();
        Queue::assertPushed(RelayOutboxMessage::class, fn ($job) => $job->messageId === $message->id);
    }
}
