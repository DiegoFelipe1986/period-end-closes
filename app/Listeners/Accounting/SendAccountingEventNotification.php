<?php

namespace App\Listeners\Accounting;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SendAccountingEventNotification implements ShouldQueue
{
    use InteractsWithQueue;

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
        $endpoint = config('services.notifications.endpoint');

        if (! $endpoint) {
            return;
        }

        $payload = [
            'event' => class_basename($event::class),
            'periodCode' => property_exists($event, 'period') ? $event->period->period_code : null,
            'correlationId' => $event->correlationId ?? null,
            'context' => $event->context ?? [],
        ];

        if (property_exists($event, 'originalEntry')) {
            $payload['context']['originalEntryId'] = $event->originalEntry->id;
            $payload['context']['reversalEntryId'] = $event->reversalEntry->id ?? null;
        }

        try {
            Http::timeout(5)
                ->acceptJson()
                ->post($endpoint, $payload)
                ->throw();
        } catch (\Throwable $exception) {
            Log::warning('Notification dispatch failed', [
                'endpoint' => $endpoint,
                'payload' => $payload,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
