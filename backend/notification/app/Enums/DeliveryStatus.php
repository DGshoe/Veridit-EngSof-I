<?php

namespace App\Enums;

enum DeliveryStatus: string
{
    case Pending = 'pendente';
    case Sent = 'enviado';
    // All retries failed: the delivery is in the DLQ (php artisan notifications:retry)
    case Failed = 'falhou';
}
