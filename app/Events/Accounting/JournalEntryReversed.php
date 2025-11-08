<?php

namespace App\Events\Accounting;

use App\Models\Domain\Accounting\AccountingPeriod;
use App\Models\Domain\Accounting\JournalEntry;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class JournalEntryReversed
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly AccountingPeriod $period,
        public readonly JournalEntry $originalEntry,
        public readonly JournalEntry $reversalEntry,
        public readonly ?int $actorId = null,
        public readonly ?string $correlationId = null
    ) {
    }
}
