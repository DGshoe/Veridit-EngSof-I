<?php

namespace App\Http\Requests;

use App\Enums\EventType;
use App\Http\Middleware\EnsureServiceToken;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Domain event published by another service (ADR-010/011). Envelope v1:
 * event_id, type, version, source, occurred_at, data.
 */
class ReceiveEventRequest extends FormRequest
{
    /**
     * EnsureServiceToken identified the producer; it may publish only its own
     * event types (Commerce cannot send identity.* events and vice versa).
     * Unknown types are left to validation (422).
     */
    public function authorize(): bool
    {
        $type = $this->eventType();

        return $type === null
            || $type->source() === $this->attributes->get(EnsureServiceToken::SOURCE_ATTRIBUTE);
    }

    protected function prepareForValidation(): void
    {
        // The authenticated producer is the source of truth, not the body.
        $this->merge(['source' => $this->attributes->get(EnsureServiceToken::SOURCE_ATTRIBUTE, $this->input('source'))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'event_id' => ['required', 'string', 'max:100'],
            'type' => ['required', 'string', Rule::in(EventType::values())],
            'version' => ['required', 'integer', Rule::in(EventType::SUPPORTED_VERSIONS)],
            'source' => ['required', 'string', 'max:30'],
            'occurred_at' => ['required', 'date'],
            'data' => ['required', 'array'],
        ] + ($this->eventType()?->dataRules() ?? []);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'type.in' => 'Tipo de evento não suportado. Use: '.implode(', ', EventType::values()).'.',
            'version.in' => 'Versão do contrato não suportada. Use: '.implode(', ', EventType::SUPPORTED_VERSIONS).'.',
        ];
    }

    public function eventType(): ?EventType
    {
        return EventType::tryFrom((string) $this->input('type'));
    }

    /**
     * Only the keys declared for this event type are kept. The recipient
     * (EventType::recipientKeys) goes to the delivery, not to the inbox copy.
     *
     * @return array<string, mixed>
     */
    public function eventData(): array
    {
        $allowed = array_map(fn ($key) => substr($key, 5), array_keys($this->eventType()->dataRules()));

        return array_intersect_key((array) $this->validated('data'), array_flip($allowed));
    }
}
