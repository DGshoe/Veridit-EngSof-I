<?php

use App\Enums\DeliveryStatus;
use App\Jobs\SendEmail;
use App\Models\EmailDelivery;
use Illuminate\Support\Facades\Artisan;

/*
| DLQ reprocessing (ADR-010/011): e-mails whose retries all failed stay with
| status "falhou". After fixing the cause (provider down, wrong credentials),
| send them again. A delivery already sent is never sent twice.
*/
Artisan::command('notifications:retry {delivery? : Id da entrega} {--all : Reenvia todas as entregas que falharam}', function () {
    $query = EmailDelivery::query()->where('status', DeliveryStatus::Failed);

    if ($id = $this->argument('delivery')) {
        $query->whereKey($id);
    } elseif (! $this->option('all')) {
        $this->table(['id', 'template', 'tentativas', 'erro', 'criado em'], $query->latest()->limit(50)->get()
            ->map(fn (EmailDelivery $d) => [$d->id, $d->template, $d->attempts, $d->last_error, $d->created_at])->all());
        $this->line('Use "notifications:retry {id}" ou "notifications:retry --all" para reenviar.');

        return;
    }

    $count = 0;
    foreach ($query->pluck('id') as $deliveryId) {
        EmailDelivery::query()->whereKey($deliveryId)->update(['status' => DeliveryStatus::Pending->value]);
        SendEmail::dispatch($deliveryId);
        $count++;
    }

    $this->info("{$count} e-mail(s) reenfileirado(s).");
})->purpose('Lista e reenvia os e-mails que falharam em todas as tentativas (DLQ)');
