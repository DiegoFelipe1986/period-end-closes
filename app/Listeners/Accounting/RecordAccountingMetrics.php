<?php

namespace App\Listeners\Accounting;

use Illuminate\Support\Facades\Log;

class RecordAccountingMetrics
{
    /**
     * Create the event listener.
     */
    public function __construct()
    {
        //
    }

    /**
     * Handle the event.
     */
    public function handle(object $event): void
    {
        $payload = [
            'metric' => 'accounting_event',
            'event' => class_basename($event::class),
            'period_code' => property_exists($event, 'period') ? $event->period->period_code : null,
            'correlation_id' => $event->correlationId ?? null,
            'timestamp' => now()->toIso8601String(),
            'context' => $event->context ?? [],
        ];

        if (property_exists($event, 'message')) {
            $payload['context']['message'] = $event->message;
        }

        if (property_exists($event, 'originalEntry')) {
            $payload['context']['original_entry_id'] = $event->originalEntry->id;
            $payload['context']['reversal_entry_id'] = $event->reversalEntry->id ?? null;
        }

        Log::info('accounting.metric', $payload);
    }
}
