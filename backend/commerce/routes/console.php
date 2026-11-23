<?php

use App\Jobs\RelayOutboxMessage;
use App\Models\OutboxMessage;
use App\Services\OutboxRelay;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Outbox sweep (ADR-011): re-queues events still pending (Notification was offline,
| all retries failed, or NOTIFICATION_SERVICE_TOKEN was configured later).
| Notification's inbox deduplicates by event_id, so a duplicate job is harmless.
*/
Artisan::command('outbox:relay {--all : Inclui eventos recentes, que ainda podem estar na fila}', function (OutboxRelay $relay) {
    if (! $relay->enabled()) {
        $this->warn('NOTIFICATION_SERVICE_TOKEN não configurado: os eventos continuam pendentes.');

        return;
    }

    $query = OutboxMessage::query()->pending();
    if (! $this->option('all')) {
        $query->where('occurred_at', '<', now()->subMinutes(10));
    }

    $count = 0;
    foreach ($query->limit(500)->pluck('id') as $id) {
        RelayOutboxMessage::dispatch($id);
        $count++;
    }

    $this->info("{$count} evento(s) pendente(s) reenfileirado(s).");
})->purpose('Reenvia ao Notification os eventos do outbox ainda não entregues (e-mails de compra)');

Schedule::command('outbox:relay')->everyFifteenMinutes()->withoutOverlapping();
