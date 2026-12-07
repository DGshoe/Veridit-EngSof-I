<?php

namespace Tests\Feature;

use App\Models\EmailDelivery;
use App\Models\InboxEvent;
use App\Notifications\MemberAddedNotification;
use App\Notifications\MemberRemovedNotification;
use App\Notifications\MemberRoleChangedNotification;
use App\Notifications\OrganizationInvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/** ADR-013 — organization e-mails (events published by Identity). */
class OrganizationEventTest extends TestCase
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

    private function membershipEvent(string $type, array $data = []): array
    {
        return [
            'event_id' => (string) Str::uuid(),
            'type' => "identity.organization.{$type}",
            'version' => 1,
            'source' => 'identity',
            'occurred_at' => '2026-12-07T12:00:00+00:00',
            'data' => $data + [
                'organization_id' => (string) Str::uuid(),
                'organization_name' => 'Souza & Lima Advogados',
                'user_id' => (string) Str::uuid(),
                'recipient_name' => 'João Lima',
                'recipient_email' => 'Joao@Exemplo.com',
                'role' => 'membro',
            ],
        ];
    }

    private function publish(array $event, string $token)
    {
        return $this->postJson('/api/v1/internal/events', $event, ['X-Service-Token' => $token]);
    }

    /** @return string rendered e-mail (subject + lines) */
    private function sentMail(string $class): string
    {
        $mail = null;
        Notification::assertSentOnDemand($class, function ($notification, $channels, AnonymousNotifiable $notifiable) use (&$mail) {
            $this->assertSame(['joao@exemplo.com' => 'João Lima'], $notifiable->routes['mail']);
            $mail = $notification->toMail($notifiable);

            return true;
        });

        return $mail->subject.' '.implode(' ', $mail->introLines).' '.implode(' ', $mail->outroLines);
    }

    public function test_invitation_email(): void
    {
        $this->publish($this->membershipEvent('invitation_created', [
            'invitation_id' => (string) Str::uuid(),
            'invited_by_name' => 'Maria Souza',
            'role' => 'administrador',
            'expires_at' => '2026-12-14T12:00:00+00:00',
        ]), self::IDENTITY)->assertStatus(202)->assertJsonPath('data.deliveries.0.template', 'convite_organizacao');

        $text = $this->sentMail(OrganizationInvitationNotification::class);
        $this->assertStringContainsString('Convite para uma organização', $text);
        $this->assertStringContainsString('**Maria Souza** convidou você', $text);
        $this->assertStringContainsString('**Souza & Lima Advogados** como **administrador**', $text);
        $this->assertStringContainsString('14/12/2026 às 09:00', $text);
    }

    public function test_member_added_role_changed_and_removed_emails(): void
    {
        $this->publish($this->membershipEvent('member_added'), self::IDENTITY)->assertStatus(202);
        $this->assertStringContainsString('como **membro**', $this->sentMail(MemberAddedNotification::class));

        $this->publish($this->membershipEvent('member_role_changed', ['role' => 'proprietario', 'previous_role' => 'administrador']), self::IDENTITY)->assertStatus(202);
        $this->assertStringContainsString('de **administrador** para **proprietário**', $this->sentMail(MemberRoleChangedNotification::class));

        $this->publish($this->membershipEvent('member_removed', ['reason' => 'organizacao_desativada']), self::IDENTITY)->assertStatus(202);
        $this->assertStringContainsString('foi desativada pelo proprietário', $this->sentMail(MemberRemovedNotification::class));
    }

    public function test_recipient_is_not_stored_in_the_inbox(): void
    {
        $event = $this->membershipEvent('member_added');
        $this->publish($event, self::IDENTITY)->assertStatus(202);

        $stored = InboxEvent::query()->sole();
        $this->assertSame('identity', $stored->source);
        $this->assertArrayNotHasKey('recipient_email', $stored->data);
        $this->assertArrayNotHasKey('recipient_name', $stored->data);
        $this->assertSame('joao@exemplo.com', EmailDelivery::query()->sole()->recipient_email);
    }

    public function test_a_producer_publishes_only_its_own_events(): void
    {
        // Commerce's token cannot publish identity.* events, and vice versa
        $this->publish($this->membershipEvent('member_added'), self::COMMERCE)->assertForbidden();

        $purchase = [
            'event_id' => (string) Str::uuid(), 'type' => 'commerce.order.failed', 'version' => 1, 'source' => 'commerce',
            'occurred_at' => '2026-12-07T12:00:00+00:00',
            'data' => [
                'order_id' => (string) Str::uuid(), 'user_id' => (string) Str::uuid(),
                'billing_name' => 'João Lima', 'billing_email' => 'joao@exemplo.com', 'package_name' => 'Básico',
                'credits' => 10, 'amount_cents' => 3000, 'payment_method' => 'pix', 'failed_at' => '2026-12-07T12:00:00+00:00',
            ],
        ];
        $this->publish($purchase, self::IDENTITY)->assertForbidden();

        // The "source" stored is the authenticated producer, not what the body claims
        $event = $this->membershipEvent('member_added');
        $event['source'] = 'commerce';
        $this->publish($event, self::IDENTITY)->assertStatus(202);
        $this->assertSame('identity', InboxEvent::query()->sole()->source);
    }

    public function test_membership_event_validation(): void
    {
        $event = $this->membershipEvent('member_removed', ['reason' => 'expulso']);
        unset($event['data']['organization_name']);

        $this->publish($event, self::IDENTITY)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['data.reason', 'data.organization_name']);
    }
}
