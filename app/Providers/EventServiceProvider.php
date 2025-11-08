<?php

namespace App\Providers;

use App\Events\Accounting\JournalEntryReversed;
use App\Events\Accounting\PeriodFailed;
use App\Events\Accounting\PeriodStateChanged;
use App\Listeners\Accounting\RecordAccountingMetrics;
use App\Listeners\Accounting\SendAccountingEventNotification;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        Event::listen(PeriodStateChanged::class, [
            RecordAccountingMetrics::class,
            SendAccountingEventNotification::class,
        ]);

        Event::listen(PeriodFailed::class, [
            RecordAccountingMetrics::class,
            SendAccountingEventNotification::class,
        ]);

        Event::listen(JournalEntryReversed::class, [
            RecordAccountingMetrics::class,
            SendAccountingEventNotification::class,
        ]);
    }
}
