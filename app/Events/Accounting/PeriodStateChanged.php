<?php

namespace App\Events\Accounting;

use App\Models\Domain\Accounting\AccountingPeriod;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PeriodStateChanged
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly AccountingPeriod $period,
        public readonly string $event,
        public readonly ?string $correlationId = null,
        public readonly array $context = []
    ) {
    }
}
