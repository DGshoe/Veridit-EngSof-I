<?php

namespace App\Http\Resources;

use App\Models\CreditTransfer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CreditTransfer */
class CreditTransferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            // relative to the logged user
            'direction' => $request->user()?->id === $this->sender_user_id ? 'enviada' : 'recebida',
            'organization' => ['id' => $this->organization_id, 'name' => $this->organization_name],
            'sender_user_id' => $this->sender_user_id,
            'recipient_user_id' => $this->recipient_user_id,
            'amount' => $this->amount,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
