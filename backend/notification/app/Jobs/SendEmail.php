<?php

namespace App\Jobs;

use App\Enums\DeliveryStatus;
use App\Models\EmailDelivery;
use App\Notifications\CaptureCompletedNotification;
use App\Notifications\CaptureFailedNotification;
use App\Notifications\CreditsReceivedNotification;
use App\Notifications\MemberAddedNotification;
use App\Notifications\MemberRemovedNotification;
use App\Notifications\MemberRoleChangedNotification;
use App\Notifications\OrganizationInvitationNotification;
use App\Notifications\PurchaseApprovedNotification;
use App\Notifications\PurchaseFailedNotification;
use App\Support\Mask;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Notifications\Notification as MailNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use LogicException;
use Throwable;

/**
 * Sends one e-mail through the provider (Laravel Mail), out of the request of
 * the service that published the event. Retries with growing intervals; when
 * all attempts fail the delivery goes to the DLQ (status "falhou").
 */
class SendEmail implements ShouldQueue
{
    use Queueable;

    public int $tries;

    public function __construct(public readonly string $deliveryId)
    {
        $this->tries = max(1, (int) config('notification.delivery.tries', 5));
    }

    /** @return list<int> seconds between attempts */
    public function backoff(): array
    {
        return (array) config('notification.delivery.backoff');
    }

    public function handle(): void
    {
        $delivery = EmailDelivery::query()->with('event')->find($this->deliveryId);

        if ($delivery === null || $delivery->status === DeliveryStatus::Sent) {
            return; // already delivered: a repeated job never sends a second e-mail
        }

        $delivery->increment('attempts');

        try {
            Notification::route('mail', [$delivery->recipient_email => $delivery->recipient_name])
                ->notify($this->message($delivery));
        } catch (Throwable $e) {
            $delivery->update(['last_error' => self::describe($e)]);

            throw $e; // the queue retries with backoff
        }

        $delivery->update(['status' => DeliveryStatus::Sent, 'sent_at' => now(), 'last_error' => null]);

        Log::info('E-mail enviado.', [
            'delivery_id' => $delivery->id,
            'event_id' => $delivery->inbox_event_id,
            'template' => $delivery->template,
            'to' => Mask::email($delivery->recipient_email),
            'attempts' => $delivery->attempts,
        ]);
    }

    /** All attempts failed: the delivery stays in the DLQ for "notifications:retry". */
    public function failed(Throwable $e): void
    {
        EmailDelivery::query()->whereKey($this->deliveryId)
            ->update(['status' => DeliveryStatus::Failed->value, 'last_error' => self::describe($e)]);

        Log::error('E-mail não enviado após todas as tentativas (DLQ).', [
            'delivery_id' => $this->deliveryId,
            'error' => $e::class,
        ]);
    }

    private function message(EmailDelivery $delivery): MailNotification
    {
        $data = $delivery->event->data;

        return match ($delivery->template) {
            'compra_aprovada' => new PurchaseApprovedNotification($data, $delivery->recipient_name),
            'compra_recusada' => new PurchaseFailedNotification($data, $delivery->recipient_name),
            'creditos_recebidos' => new CreditsReceivedNotification($data, $delivery->recipient_name),
            'convite_organizacao' => new OrganizationInvitationNotification($data, $delivery->recipient_name),
            'membro_adicionado' => new MemberAddedNotification($data, $delivery->recipient_name),
            'cargo_alterado' => new MemberRoleChangedNotification($data, $delivery->recipient_name),
            'membro_removido' => new MemberRemovedNotification($data, $delivery->recipient_name),
            'captura_concluida' => new CaptureCompletedNotification($data, $delivery->recipient_name),
            'captura_falhou' => new CaptureFailedNotification($data, $delivery->recipient_name),
            default => throw new LogicException("Template desconhecido: {$delivery->template}"),
        };
    }

    private static function describe(Throwable $e): string
    {
        return mb_strimwidth($e::class.': '.$e->getMessage(), 0, 255, '...');
    }
}
