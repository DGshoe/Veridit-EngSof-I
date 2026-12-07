<?php

namespace Tests\Feature;

use App\Models\CreditTransfer;
use App\Models\LedgerEntry;
use App\Models\OutboxMessage;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ADR-013/014: organizations own no credits. Any active member transfers
 * credits from their personal wallet to another active member of the same
 * organization; membership is confirmed with Identity at transfer time.
 */
class CreditTransferTest extends TestCase
{
    use RefreshDatabase;

    private string $orgId;

    private string $ana;

    private string $bruno;

    private string $outsider;

    /** @var array<string, array<string, string>> organization id → (user id → role) */
    private array $memberships = [];

    private bool $identityDown = false;

    private int $identityCalls = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgId = (string) Str::uuid();
        $this->ana = (string) Str::uuid();
        $this->bruno = (string) Str::uuid();
        $this->outsider = (string) Str::uuid();
        $this->memberships = [$this->orgId => [$this->ana => 'membro', $this->bruno => 'membro']];

        Http::fake(function (Request $request) {
            $this->identityCalls++;
            if ($this->identityDown) {
                throw new ConnectionException('identity offline');
            }

            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            if ($path === '/api/v1/internal/events') { // Notification (outbox relay)
                return Http::response(['message' => 'Evento recebido.'], 202);
            }
            if (! preg_match('#^/api/v1/internal/organizations/([^/]+)/members/([^/]+)$#', $path, $m)
                || ($request->header('X-Service-Token')[0] ?? null) !== 'testing-only-identity-token') {
                return Http::response(['message' => 'Não autenticado.'], 401);
            }

            [$org, $user] = [$m[1], $m[2]];
            $role = $this->memberships[$org][$user] ?? null;
            if ($role === null) {
                return Http::response(['message' => 'Vínculo não encontrado.'], 404);
            }

            return Http::response(['data' => [
                'organization' => ['id' => $org, 'name' => 'Silva & Souza Advogados', 'status' => 'ativa'],
                'user_id' => $user,
                'role' => $role,
                'user' => ['name' => $user === $this->bruno ? 'Bruno Lima' : 'Ana Silva', 'email' => "{$user}@exemplo.com"],
            ]]);
        });
    }

    private function fund(string $userId, int $credits): void
    {
        app(WalletService::class)->credit($userId, $credits, 'compra', 'order', (string) Str::uuid());
    }

    private function balance(string $userId): int
    {
        return app(WalletService::class)->balanceOf($userId);
    }

    private function transfer(string $from, string $to, int $amount, array $headers = [], ?string $orgId = null)
    {
        return $this->postJson('/api/v1/wallet/transfers', [
            'organization_id' => $orgId ?? $this->orgId, 'recipient_user_id' => $to, 'amount' => $amount,
        ], $this->asUser($from) + $headers);
    }

    public function test_member_transfers_credits_to_another_member(): void
    {
        $this->fund($this->ana, 10);

        $this->transfer($this->ana, $this->bruno, 4)->assertCreated()
            ->assertJsonPath('data.balance', 6)
            ->assertJsonPath('data.transfer.direction', 'enviada')
            ->assertJsonPath('data.transfer.organization.name', 'Silva & Souza Advogados')
            ->assertJsonPath('data.transfer.amount', 4);

        $this->assertSame(6, $this->balance($this->ana));
        $this->assertSame(4, $this->balance($this->bruno));

        // one debit (sender) + one credit (recipient), both referencing the transfer
        $transfer = CreditTransfer::query()->sole();
        $entries = LedgerEntry::query()->where('reference_type', 'transfer')->where('reference_id', $transfer->id)->get();
        $this->assertCount(2, $entries);
        $this->assertSame('transferencia_enviada', $entries->firstWhere('user_id', $this->ana)->reason);
        $this->assertSame('transferencia_recebida', $entries->firstWhere('user_id', $this->bruno)->reason);
    }

    public function test_transfer_records_the_recipient_email_event_in_the_outbox(): void
    {
        $this->fund($this->ana, 10);
        $key = ['Idempotency-Key' => 'transf-mail-01'];

        $this->transfer($this->ana, $this->bruno, 4, $key)->assertCreated();
        $this->transfer($this->ana, $this->bruno, 4, $key)->assertOk(); // replay: no second e-mail

        $message = OutboxMessage::query()->sole();
        $transfer = CreditTransfer::query()->sole();
        $this->assertSame('commerce.transfer.received', $message->type);
        $this->assertSame($transfer->id, $message->payload['transfer_id']);
        $this->assertSame($this->bruno, $message->payload['user_id']);
        $this->assertSame('Bruno Lima', $message->payload['recipient_name']);
        $this->assertSame("{$this->bruno}@exemplo.com", $message->payload['recipient_email']);
        $this->assertSame('Ana Silva', $message->payload['sender_name']);
        $this->assertSame('Silva & Souza Advogados', $message->payload['organization_name']);
        $this->assertSame(4, $message->payload['amount']);
        $this->assertSame(4, $message->payload['balance']);
        $this->assertArrayNotHasKey('package_name', $message->payload);
    }

    public function test_failed_transfer_records_no_event(): void
    {
        $this->fund($this->ana, 2);
        $this->transfer($this->ana, $this->bruno, 5)->assertStatus(422);
        $this->assertSame(0, OutboxMessage::query()->count());
    }

    public function test_relay_publishes_the_transfer_event_to_notification(): void
    {
        config(['commerce.notification.service_token' => 'token-notification-teste']);
        $this->fund($this->ana, 10);
        $this->transfer($this->ana, $this->bruno, 4)->assertCreated();

        $published = collect(Http::recorded())->map(fn ($pair) => $pair[0])
            ->first(fn (Request $r) => str_ends_with($r->url(), '/api/v1/internal/events'));
        $this->assertNotNull($published);
        $this->assertSame('commerce.transfer.received', $published['type']);
        $this->assertSame('commerce', $published['source']);
        $this->assertSame('Bruno Lima', $published['data']['recipient_name']);
        $this->assertArrayNotHasKey('package_name', $published['data']);
    }

    public function test_statements_and_transfer_lists_show_both_sides(): void
    {
        $this->fund($this->ana, 10);
        $this->transfer($this->ana, $this->bruno, 3)->assertCreated();

        $this->getJson('/api/v1/wallet/entries?type=credito', $this->asUser($this->bruno))
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reason', 'transferencia_recebida')
            ->assertJsonPath('data.0.reference.type', 'transfer');

        $this->getJson('/api/v1/wallet/transfers', $this->asUser($this->bruno))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.direction', 'recebida');
        $this->getJson('/api/v1/wallet/transfers?direction=enviada', $this->asUser($this->bruno))
            ->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/wallet/transfers', $this->asUser($this->outsider))
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_insufficient_balance_is_422_and_nothing_moves(): void
    {
        $this->fund($this->ana, 2);

        $this->transfer($this->ana, $this->bruno, 5)->assertStatus(422)->assertJsonPath('message', 'Saldo insuficiente.');

        $this->assertSame(2, $this->balance($this->ana));
        $this->assertSame(0, $this->balance($this->bruno));
        $this->assertSame(0, CreditTransfer::query()->count()); // transfer row rolled back too
    }

    public function test_sender_outside_the_organization_is_403(): void
    {
        $this->fund($this->outsider, 10);
        $this->transfer($this->outsider, $this->bruno, 1)->assertForbidden();
        $this->assertSame(10, $this->balance($this->outsider));
    }

    public function test_recipient_outside_the_organization_is_422(): void
    {
        $this->fund($this->ana, 10);
        $this->transfer($this->ana, $this->outsider, 1)->assertStatus(422)->assertJsonValidationErrors('recipient_user_id');
        $this->assertSame(10, $this->balance($this->ana));
    }

    public function test_members_of_different_organizations_cannot_share(): void
    {
        $otherOrg = (string) Str::uuid();
        $this->memberships[$otherOrg] = [$this->outsider => 'proprietario'];
        $this->fund($this->ana, 10);

        // Ana is in orgId, the outsider only in otherOrg: no organization in common
        $this->transfer($this->ana, $this->outsider, 1)->assertStatus(422);
        $this->transfer($this->ana, $this->outsider, 1, orgId: $otherOrg)->assertForbidden();
    }

    public function test_removed_member_cannot_transfer_even_with_a_valid_token(): void
    {
        $this->fund($this->ana, 10);
        unset($this->memberships[$this->orgId][$this->ana]); // removed in Identity

        $this->transfer($this->ana, $this->bruno, 1)->assertForbidden();
    }

    public function test_cannot_transfer_to_yourself(): void
    {
        $this->fund($this->ana, 10);
        $this->transfer($this->ana, $this->ana, 1)->assertStatus(422)->assertJsonValidationErrors('recipient_user_id');
        $this->assertSame(0, $this->identityCalls);
    }

    public function test_identity_down_is_503_and_nothing_moves(): void
    {
        $this->fund($this->ana, 10);
        $this->identityDown = true;

        $this->transfer($this->ana, $this->bruno, 1)->assertStatus(503);
        $this->assertSame(10, $this->balance($this->ana));
        $this->assertSame(0, CreditTransfer::query()->count());
    }

    public function test_same_idempotency_key_transfers_once(): void
    {
        $this->fund($this->ana, 10);
        $key = ['Idempotency-Key' => 'transf-0001'];

        $id = $this->transfer($this->ana, $this->bruno, 3, $key)->assertCreated()->json('data.transfer.id');
        $this->transfer($this->ana, $this->bruno, 3, $key)->assertOk()
            ->assertJsonPath('data.transfer.id', $id)->assertJsonPath('data.balance', 7);
        $this->transfer($this->ana, $this->bruno, 5, $key)->assertStatus(409);

        $this->assertSame(7, $this->balance($this->ana));
        $this->assertSame(3, $this->balance($this->bruno));
    }

    public function test_input_is_validated(): void
    {
        $this->transfer($this->ana, $this->bruno, 0)->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->transfer($this->ana, 'abc', 1)->assertStatus(422)->assertJsonValidationErrors('recipient_user_id');
        $this->transfer($this->ana, $this->bruno, 1, orgId: 'abc')->assertStatus(422)->assertJsonValidationErrors('organization_id');
        $this->transfer($this->ana, $this->bruno, 1, ['Idempotency-Key' => 'x'])->assertStatus(422)->assertJsonValidationErrors('idempotency_key');
    }

    public function test_requires_authentication(): void
    {
        $this->postJson('/api/v1/wallet/transfers', [])->assertUnauthorized();
        $this->getJson('/api/v1/wallet/transfers')->assertUnauthorized();
    }
}
