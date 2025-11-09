<?php

namespace App\Providers;

use App\Events\Accounting\JournalEntryReversed;
use App\Events\Accounting\PeriodFailed;
use App\Events\Accounting\PeriodStateChanged;
use App\Listeners\Accounting\RecordAccountingMetrics;
use App\Listeners\Accounting\SendAccountingEventNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /** @var array<class-string, array<int, class-string>> */
    protected $listen = [
        PeriodStateChanged::class => [
            RecordAccountingMetrics::class,
            SendAccountingEventNotification::class,
        ],
        PeriodFailed::class => [
            RecordAccountingMetrics::class,
            SendAccountingEventNotification::class,
        ],
        JournalEntryReversed::class => [
            RecordAccountingMetrics::class,
            SendAccountingEventNotification::class,
        ],
    ];
}
