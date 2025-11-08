<?php

namespace App\Exceptions;

use App\Models\Domain\Accounting\AccountingPeriod;
use RuntimeException;

class PeriodClosingException extends RuntimeException
{
    public static function invalidStatus(AccountingPeriod $period): self
    {
        return new self(sprintf(
            'Period %s cannot be closed from status %s.',
            $period->period_code,
            $period->status
        ));
    }

    public static function missingJournalEntries(AccountingPeriod $period): self
    {
        return new self(sprintf(
            'Period %s has no journal entries to validate.',
            $period->period_code
        ));
    }

    public static function unbalancedEntries(array $entryNumbers): self
    {
        $list = implode(', ', $entryNumbers);

        return new self("Unbalanced journal entries detected: {$list}");
    }

    public static function missingSourceDocuments(string $type, int $expected, int $calculated): self
    {
        return new self(sprintf(
            'Inconsistency detected for %s: expected %d, found %d.',
            $type,
            $expected,
            $calculated
        ));
    }

    public static function cannotReopen(AccountingPeriod $period): self
    {
        return new self(sprintf(
            'Period %s cannot be reopened from status %s.',
            $period->period_code,
            $period->status
        ));
    }

    public static function reversalSourceMismatch(AccountingPeriod $period): self
    {
        return new self(sprintf(
            'One or more journal entries do not belong to period %s.',
            $period->period_code
        ));
    }
}

