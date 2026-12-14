<?php

namespace Tests\Feature;

use App\Models\EmailDelivery;
use App\Models\InboxEvent;
use App\Notifications\CaptureCompletedNotification;
use App\Notifications\CaptureFailedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/** REQ10/REQ11 — e-mails of captures and recordings (events published by Evidence). */
class CaptureEventTest extends TestCase
{
    use RefreshDatabase;

    private const EVIDENCE = 'token-evidence-de-teste';

    private const COMMERCE = 'token-commerce-de-teste';

    private const CAPTURE_ID = '3e03a1be-a9cf-431d-a411-ec5b497086f3';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'notification.service_tokens' => ['commerce' => self::COMMERCE, 'identity' => null, 'evidence' => self::EVIDENCE],
            'notification.frontend_url' => 'https://veridit.test',
        ]);
        Notification::fake();
    }

    private function captureEvent(string $type, array $data = []): array
    {
        $specific = $type === 'evidence.capture.completed'
            ? ['sha256' => str_repeat('9f2c', 15).'a71e', 'completed_at' => '2026-12-12T17:02:17+00:00']
            : ['credits_refunded' => true, 'failed_at' => '2026-12-12T17:05:00+00:00'];

        return [
            'event_id' => (string) Str::uuid(),
            'type' => $type,
            'version' => 1,
            'source' => 'evidence',
            'occurred_at' => '2026-12-12T17:02:18+00:00',
            'data' => $data + $specific + [
                'capture_id' => self::CAPTURE_ID,
                'user_id' => (string) Str::uuid(),
                'recipient_name' => 'Júlio César Coelho',
                'recipient_email' => 'Julio@Exemplo.com',
                'title' => 'Página do produto',
                'url' => 'https://www.loja-exemplo.com.br/produto/123',
                'capture_type' => 'imagem',
            ],
        ];
    }

    private function publish(array $event, string $token = self::EVIDENCE)
    {
        return $this->postJson('/api/v1/internal/events', $event, ['X-Service-Token' => $token]);
    }

    private function sentMail(string $class): object
    {
        $mail = null;
        Notification::assertSentOnDemand($class, function ($notification, $channels, AnonymousNotifiable $notifiable) use (&$mail) {
            $this->assertSame(['julio@exemplo.com' => 'Júlio César Coelho'], $notifiable->routes['mail']);
            $mail = $notification->toMail($notifiable);

            return true;
        });

        return $mail;
    }

    public function test_capture_completed_email(): void
    {
        $event = $this->captureEvent('evidence.capture.completed');

        $this->publish($event)
            ->assertStatus(202)
            ->assertJsonPath('data.deliveries.0.template', 'captura_concluida');

        $mail = $this->sentMail(CaptureCompletedNotification::class);
        $text = implode(' ', $mail->introLines).' '.implode(' ', $mail->outroLines);

        $this->assertSame('Registro Nº 3E03A1BE concluído: loja-exemplo.com.br/produto/123', $mail->subject);
        $this->assertSame('Olá, Júlio!', $mail->greeting);
        $this->assertStringContainsString('A captura que você pediu terminou', $text);
        $this->assertStringContainsString('**Formato:** Captura de tela', $text);
        $this->assertStringContainsString('**Registrado em:** 12/12/2026 às 14:02', $text);
        $this->assertStringContainsString('**Hash SHA-256:** 9f2c…a71e', $text);
        $this->assertStringContainsString('relatório (PDF)', $text);
        $this->assertSame('https://veridit.test/details?id='.self::CAPTURE_ID, $mail->actionUrl);

        // recipient only in the delivery; repeated event sends nothing new
        $stored = InboxEvent::query()->sole();
        $this->assertSame('evidence', $stored->source);
        $this->assertArrayNotHasKey('recipient_email', $stored->data);
        $this->assertArrayNotHasKey('recipient_name', $stored->data);
        $this->publish($event)->assertOk();
        $this->assertSame(1, EmailDelivery::query()->count());
    }

    public function test_recording_completed_email_mentions_the_recording(): void
    {
        $this->publish($this->captureEvent('evidence.capture.completed', ['capture_type' => 'video']))->assertStatus(202);

        $mail = $this->sentMail(CaptureCompletedNotification::class);
        $text = implode(' ', $mail->introLines);

        $this->assertStringContainsString('A gravação que você pediu terminou', $text);
        $this->assertStringContainsString('**Formato:** Vídeo de navegação', $text);
    }

    public function test_capture_failed_email_with_refund(): void
    {
        $this->publish($this->captureEvent('evidence.capture.failed'))
            ->assertStatus(202)
            ->assertJsonPath('data.deliveries.0.template', 'captura_falhou');

        $mail = $this->sentMail(CaptureFailedNotification::class);
        $text = implode(' ', $mail->introLines).' '.implode(' ', $mail->outroLines);

        $this->assertSame('Não foi possível concluir o registro Nº 3E03A1BE', $mail->subject);
        $this->assertStringContainsString('não conseguimos concluir a captura', $text);
        $this->assertStringContainsString('voltaram para o seu saldo', $text);
        $this->assertSame('https://veridit.test/taking', $mail->actionUrl);
    }

    public function test_capture_failed_email_without_refund(): void
    {
        $this->publish($this->captureEvent('evidence.capture.failed', ['credits_refunded' => false]))->assertStatus(202);

        $text = implode(' ', $this->sentMail(CaptureFailedNotification::class)->introLines);

        $this->assertStringNotContainsString('voltaram para o seu saldo', $text);
        $this->assertStringContainsString('responda a este e-mail', $text);
    }

    public function test_only_evidence_publishes_capture_events(): void
    {
        $this->publish($this->captureEvent('evidence.capture.completed'), self::COMMERCE)->assertForbidden();
        $this->publish($this->captureEvent('commerce.order.paid'), self::EVIDENCE)->assertForbidden();
        $this->assertSame(0, InboxEvent::query()->count());
    }

    public function test_capture_event_validation(): void
    {
        $event = $this->captureEvent('evidence.capture.completed', ['sha256' => 'nao-e-hash', 'capture_type' => 'audio']);
        unset($event['data']['recipient_email'], $event['data']['capture_id']);

        $this->publish($event)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['data.sha256', 'data.capture_type', 'data.recipient_email', 'data.capture_id']);

        $failed = $this->captureEvent('evidence.capture.failed');
        unset($failed['data']['credits_refunded']);
        $this->publish($failed)->assertUnprocessable()->assertJsonValidationErrors(['data.credits_refunded']);
    }

    public function test_evidence_token_not_configured_is_401(): void
    {
        config(['notification.service_tokens.evidence' => null]);

        $this->publish($this->captureEvent('evidence.capture.completed'))->assertUnauthorized();
    }
}
