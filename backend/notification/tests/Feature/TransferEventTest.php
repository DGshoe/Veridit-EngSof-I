<?php

namespace Tests\Feature;

use App\Models\EmailDelivery;
use App\Models\InboxEvent;
use App\Notifications\CreditsReceivedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/** ADR-014 — e-mail to the member who received credits from another member (event published by Commerce). */
class TransferEventTest extends TestCase
{
    use RefreshDatabase;

    private const COMMERCE = 'token-commerce-de-teste';

    private const IDENTITY = 'token-identity-de-teste';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'notification.service_tokens' => ['commerce' => self::COMMERCE, 'identity' => self::IDENTITY],
            'notification.frontend_url' => 'https://veridit.test',
        ]);
        Notification::fake();
    }

    private function transferEvent(array $data = []): array
    {
        return [
            'event_id' => (string) Str::uuid(),
            'type' => 'commerce.transfer.received',
            'version' => 1,
            'source' => 'commerce',
            'occurred_at' => '2026-12-07T15:30:00+00:00',
            'data' => $data + [
                'transfer_id' => (string) Str::uuid(),
                'organization_id' => (string) Str::uuid(),
                'organization_name' => 'Souza & Lima Advogados',
                'user_id' => (string) Str::uuid(),
                'recipient_name' => 'João Lima',
                'recipient_email' => 'Joao@Exemplo.com',
                'sender_name' => 'Maria Souza',
                'amount' => 4,
                'balance' => 9,
                'transferred_at' => '2026-12-07T15:30:00+00:00',
            ],
        ];
    }

    private function publish(array $event, string $token)
    {
        return $this->postJson('/api/v1/internal/events', $event, ['X-Service-Token' => $token]);
    }

    public function test_credits_received_email(): void
    {
        $event = $this->transferEvent();
        $this->publish($event, self::COMMERCE)
            ->assertStatus(202)
            ->assertJsonPath('data.deliveries.0.template', 'creditos_recebidos');

        $mail = null;
        Notification::assertSentOnDemand(CreditsReceivedNotification::class, function ($notification, $channels, AnonymousNotifiable $notifiable) use (&$mail) {
            $this->assertSame(['joao@exemplo.com' => 'João Lima'], $notifiable->routes['mail']);
            $mail = $notification->toMail($notifiable);

            return true;
        });

        $text = $mail->subject.' '.implode(' ', $mail->introLines);
        $this->assertStringContainsString('Você recebeu créditos', $text);
        $this->assertStringContainsString('**Maria Souza** transferiu **4 créditos** para você pela organização **Souza & Lima Advogados**', $text);
        $this->assertStringContainsString('07/12/2026 às 12:30', $text);
        $this->assertStringContainsString('Seu saldo agora é de **9 créditos**', $text);
        $this->assertSame('https://veridit.test/organizacoes/'.$event['data']['organization_id'], $mail->actionUrl);

        // the recipient goes only to the delivery; a repeated event sends nothing new
        $stored = InboxEvent::query()->sole();
        $this->assertArrayNotHasKey('recipient_email', $stored->data);
        $this->assertArrayNotHasKey('recipient_name', $stored->data);
        $this->assertSame('Maria Souza', $stored->data['sender_name']);
        $this->publish($event, self::COMMERCE)->assertOk();
        $this->assertSame(1, EmailDelivery::query()->count());
    }

    public function test_only_commerce_publishes_transfer_events(): void
    {
        $this->publish($this->transferEvent(), self::IDENTITY)->assertForbidden();
        $this->assertSame(0, InboxEvent::query()->count());
    }

    public function test_transfer_event_validation(): void
    {
        $event = $this->transferEvent(['amount' => 0]);
        unset($event['data']['sender_name'], $event['data']['recipient_email']);

        $this->publish($event, self::COMMERCE)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['data.amount', 'data.sender_name', 'data.recipient_email']);
    }
}
