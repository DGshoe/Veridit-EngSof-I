<?php

namespace Tests\Feature;

use App\Jobs\SendEmail;
use App\Models\EmailDelivery;
use App\Models\InboxEvent;
use App\Notifications\PurchaseApprovedNotification;
use App\Notifications\PurchaseFailedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/** ADR-010/011 — domain events -> inbox -> queue -> e-mail (REQ07: purchase e-mails). */
class EventTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'token-de-servico-de-teste';

    protected function setUp(): void
    {
        parent::setUp();
        config(['notification.service_tokens' => ['commerce' => self::TOKEN, 'identity' => ''], 'notification.frontend_url' => 'https://veridit.test']);
        Notification::fake();
    }

    private function paidEvent(array $overrides = []): array
    {
        return array_replace_recursive([
            'event_id' => (string) Str::uuid(),
            'type' => 'commerce.order.paid',
            'version' => 1,
            'source' => 'commerce',
            'occurred_at' => '2026-11-17T15:04:00+00:00',
            'data' => [
                'order_id' => '01a1ea0c-5f3e-7d21-9a52-0b5f7c1d2e3f',
                'user_id' => (string) Str::uuid(),
                'billing_name' => 'Maria Souza',
                'billing_email' => 'Maria@Exemplo.com',
                'package_name' => 'Médio',
                'credits' => 25,
                'amount_cents' => 6500,
                'payment_method' => 'pix',
                'balance' => 35,
                'paid_at' => '2026-11-17T15:04:00+00:00',
            ],
        ], $overrides);
    }

    private function failedEvent(): array
    {
        $event = $this->paidEvent(['type' => 'commerce.order.failed']);
        unset($event['data']['balance'], $event['data']['paid_at']);
        $event['data']['failed_at'] = '2026-11-17T15:34:00+00:00';
        $event['data']['payment_method'] = 'mercadopago';

        return $event;
    }

    private function publish(array $event, ?string $token = self::TOKEN)
    {
        return $this->postJson('/api/v1/internal/events', $event, $token === null ? [] : ['X-Service-Token' => $token]);
    }

    public function test_requires_the_service_token(): void
    {
        $this->publish($this->paidEvent(), null)->assertUnauthorized()->assertExactJson(['message' => 'Não autenticado.']);
        $this->publish($this->paidEvent(), 'errado')->assertUnauthorized();

        config(['notification.service_tokens' => ['commerce' => '', 'identity' => '']]);
        $this->publish($this->paidEvent(), '')->assertUnauthorized();

        Notification::assertNothingSent();
        $this->assertSame(0, InboxEvent::query()->count());
    }

    public function test_paid_order_sends_the_purchase_confirmation(): void
    {
        $event = $this->paidEvent();

        $this->publish($event)->assertStatus(202)
            ->assertJsonPath('data.event_id', $event['event_id'])
            ->assertJsonPath('data.deliveries.0.template', 'compra_aprovada')
            ->assertJsonPath('message', 'Evento recebido; e-mail enfileirado para envio.');

        Notification::assertSentOnDemand(PurchaseApprovedNotification::class, function ($notification, $channels, $notifiable) {
            $mail = $notification->toMail($notifiable);
            $text = implode("\n", $mail->introLines);

            return $notifiable->routes['mail'] === ['maria@exemplo.com' => 'Maria Souza']
                && $mail->subject === 'Pagamento confirmado — Veridit'
                && $mail->greeting === 'Olá, Maria Souza!'
                && str_contains($text, '**Pacote:** Médio (25 créditos)')
                && str_contains($text, '**Valor:** R$ 65,00')
                && str_contains($text, '**Forma de pagamento:** PIX')
                && str_contains($text, '**Pago em:** 17/11/2026 às 12:04')
                && str_contains($text, '**Saldo atual:** 35 créditos')
                && str_contains($text, '**Pedido:** 01A1EA0C')
                && $mail->actionUrl === 'https://veridit.test'
                && $mail->rawAttachments === [] && $mail->attachments === []; // ADR-010: no attachments
        });

        $delivery = EmailDelivery::query()->sole();
        $this->assertSame('enviado', $delivery->status->value);
        $this->assertSame(1, $delivery->attempts);
        $this->assertNotNull($delivery->sent_at);
    }

    public function test_failed_order_sends_the_refusal(): void
    {
        $this->publish($this->failedEvent())->assertStatus(202);

        Notification::assertSentOnDemand(PurchaseFailedNotification::class, function ($notification, $channels, $notifiable) {
            $mail = $notification->toMail($notifiable);

            return $mail->subject === 'Pagamento não aprovado — Veridit'
                && in_array('**Forma de pagamento:** Mercado Pago', $mail->introLines, true)
                && $mail->actionUrl === 'https://veridit.test/packages';
        });
    }

    public function test_inbox_processes_a_repeated_event_once(): void
    {
        $event = $this->paidEvent();

        $this->publish($event)->assertStatus(202);
        $this->publish($event)->assertOk()
            ->assertJsonPath('data.deliveries.0.status', 'enviado')
            ->assertJsonPath('message', 'Evento já recebido; nenhum e-mail novo foi enviado.');

        Notification::assertSentOnDemandTimes(PurchaseApprovedNotification::class, 1);
        $this->assertSame(1, InboxEvent::query()->count());
        $this->assertSame(1, EmailDelivery::query()->count());
    }

    public function test_the_email_is_queued_in_the_same_transaction_as_the_inbox(): void
    {
        Queue::fake([SendEmail::class]);

        $this->publish($this->paidEvent())->assertStatus(202)->assertJsonPath('data.deliveries.0.status', 'pendente');

        $delivery = EmailDelivery::query()->sole();
        Queue::assertPushed(SendEmail::class, fn (SendEmail $job) => $job->deliveryId === $delivery->id);
        Notification::assertNothingSent();
    }

    public function test_validation_of_the_envelope_and_of_the_event_data(): void
    {
        $this->publish(['type' => 'evidence.capture.done', 'version' => 2])->assertUnprocessable()
            ->assertJsonValidationErrors(['event_id', 'type', 'version', 'occurred_at', 'data'])
            ->assertJsonPath('errors.type.0', 'Tipo de evento não suportado. Use: commerce.order.paid, commerce.order.failed, commerce.transfer.received, identity.organization.invitation_created, identity.organization.member_added, identity.organization.member_role_changed, identity.organization.member_removed, evidence.capture.completed, evidence.capture.failed.');

        $event = $this->paidEvent();
        unset($event['data']['balance'], $event['data']['billing_email']);
        $this->publish($event)->assertUnprocessable()->assertJsonValidationErrors(['data.balance', 'data.billing_email']);

        $this->publish($this->paidEvent(['data' => ['billing_email' => 'nao-e-email']]))->assertUnprocessable()
            ->assertJsonValidationErrors('data.billing_email');

        Notification::assertNothingSent();
    }

    public function test_only_declared_data_is_stored_and_the_recipient_stays_out_of_the_inbox(): void
    {
        $this->publish($this->paidEvent(['data' => ['cpf' => '52998224725', 'password' => 'x']]))->assertStatus(202);

        $data = InboxEvent::query()->sole()->data;
        foreach (['cpf', 'password', 'billing_email', 'billing_name'] as $key) {
            $this->assertArrayNotHasKey($key, $data);
        }
        $this->assertSame(25, $data['credits']);
        $this->assertSame('maria@exemplo.com', EmailDelivery::query()->sole()->recipient_email);
    }

    public function test_provider_failure_is_retried_and_ends_in_the_dlq(): void
    {
        Queue::fake([SendEmail::class]);
        $this->publish($this->paidEvent())->assertStatus(202);
        $delivery = EmailDelivery::query()->sole();

        Notification::shouldReceive('send')->andThrow(new RuntimeException('SMTP fora do ar'));
        $job = new SendEmail($delivery->id);
        $this->assertSame(5, $job->tries);
        $this->assertSame([60, 300, 900, 3600], $job->backoff());

        try {
            $job->handle();
            $this->fail('A falha deveria ser propagada para a fila tentar de novo.');
        } catch (RuntimeException) {
        }
        $delivery->refresh();
        $this->assertSame('pendente', $delivery->status->value);
        $this->assertSame(1, $delivery->attempts);
        $this->assertStringContainsString('SMTP fora do ar', $delivery->last_error);

        // Last attempt failed: dead-letter
        $job->failed(new RuntimeException('SMTP fora do ar'));
        $this->assertSame('falhou', $delivery->fresh()->status->value);
    }

    public function test_dlq_is_reprocessed_by_the_retry_command(): void
    {
        Queue::fake([SendEmail::class]);
        $this->publish($this->paidEvent())->assertStatus(202);
        $delivery = EmailDelivery::query()->sole();
        $delivery->update(['status' => 'falhou', 'last_error' => 'SMTP fora do ar']);
        Queue::fake([SendEmail::class]); // reset the record of pushed jobs

        $this->artisan('notifications:retry')->expectsOutputToContain('notifications:retry --all')->assertSuccessful();
        Queue::assertNothingPushed();

        $this->artisan('notifications:retry --all')->expectsOutputToContain('1 e-mail(s) reenfileirado(s).')->assertSuccessful();
        Queue::assertPushed(SendEmail::class, fn (SendEmail $job) => $job->deliveryId === $delivery->id);
        $this->assertSame('pendente', $delivery->fresh()->status->value);

        // The queued job now delivers it
        (new SendEmail($delivery->id))->handle();
        $this->assertSame('enviado', $delivery->fresh()->status->value);
        Notification::assertSentOnDemandTimes(PurchaseApprovedNotification::class, 1);
    }

    public function test_a_sent_email_is_never_sent_again(): void
    {
        $this->publish($this->paidEvent())->assertStatus(202);
        $delivery = EmailDelivery::query()->sole();

        (new SendEmail($delivery->id))->handle(); // e.g. a duplicated job

        Notification::assertSentOnDemandTimes(PurchaseApprovedNotification::class, 1);
        $this->assertSame(1, $delivery->fresh()->attempts);
    }
}
