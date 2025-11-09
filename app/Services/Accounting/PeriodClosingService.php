<?php

namespace App\Services\Accounting;

use App\Events\Accounting\JournalEntryReversed;
use App\Events\Accounting\PeriodFailed;
use App\Events\Accounting\PeriodStateChanged;
use App\Exceptions\PeriodClosingException;
use App\Models\Domain\Accounting\AccountingPeriod;
use App\Models\Domain\Accounting\AuditLog;
use App\Models\Domain\Accounting\JournalEntry;
use App\Models\Domain\Accounting\PeriodAggregate;
use App\Models\Domain\Sales\Invoice;
use App\Models\Domain\Sales\Receipt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PeriodClosingService
{
    /**
     * Ejecuta el flujo completo de cierre para un periodo contable.
     *
     * @throws PeriodClosingException
     */
    public function close(AccountingPeriod $period, ?int $actorId = null, ?string $correlationId = null): AccountingPeriod
    {
        if (! $period->isClosable()) {
            throw PeriodClosingException::invalidStatus($period);
        }

        try {
            DB::transaction(function () use ($period, $actorId, $correlationId) {
                $this->markStatus($period, AccountingPeriod::STATUS_VALIDATING);
                $this->log($period, 'period.validating', 'info', $correlationId, [
                    'actor_id' => $actorId,
                ]);

                $this->validatePeriod($period);
                $period->forceFill(['validated_at' => now(), 'correlation_id' => $correlationId])->save();

                $this->markStatus($period, AccountingPeriod::STATUS_AGGREGATING);
                $this->log($period, 'period.aggregating', 'info', $correlationId);

                $aggregates = $this->aggregatePeriod($period);
                $period->forceFill(['aggregated_at' => now()])->save();

                $this->markStatus($period, AccountingPeriod::STATUS_LOCKED);
                $period->forceFill([
                    'locked_at' => now(),
                    'closed_by' => $actorId,
                ])->save();
                $this->log($period, 'period.locked', 'info', $correlationId, [
                    'actor_id' => $actorId,
                ]);

                $this->markStatus($period, AccountingPeriod::STATUS_PUBLISHED);
                $period->forceFill([
                    'published_at' => now(),
                ])->save();
                $this->log($period, 'period.published', 'info', $correlationId);

                $this->carryForwardBalances($period, $aggregates, $correlationId);
            });
        } catch (\Throwable $exception) {
            $period->refresh();
            $period->forceFill([
                'status' => AccountingPeriod::STATUS_FAILED,
            ])->save();
            $period->increment('retry_count');

            $this->log($period, 'period.failed', 'error', $correlationId, [
                'message' => $exception->getMessage(),
            ]);

            throw $exception;
        }

        return $period->refresh();
    }

    protected function validatePeriod(AccountingPeriod $period): void
    {
        $entries = $period->journalEntries()->with('lines')->get();

        if ($entries->isEmpty()) {
            throw PeriodClosingException::missingJournalEntries($period);
        }

        $unbalanced = $entries->filter(fn (JournalEntry $entry) => ! $this->entryIsBalanced($entry));

        if ($unbalanced->isNotEmpty()) {
            throw PeriodClosingException::unbalancedEntries($unbalanced->pluck('entry_number')->all());
        }

        $expectedInvoices = $period->invoices()->count();
        $postedInvoices = $period->journalEntries()
            ->where('source_type', Invoice::class)
            ->distinct('source_id')
            ->count('source_id');

        if ($expectedInvoices !== $postedInvoices) {
            throw PeriodClosingException::missingSourceDocuments('invoices', $expectedInvoices, $postedInvoices);
        }

        $expectedReceipts = $period->receipts()->count();
        $postedReceipts = $period->journalEntries()
            ->where('source_type', Receipt::class)
            ->distinct('source_id')
            ->count('source_id');

        if ($expectedReceipts !== $postedReceipts) {
            throw PeriodClosingException::missingSourceDocuments('receipts', $expectedReceipts, $postedReceipts);
        }
    }

    protected function aggregatePeriod(AccountingPeriod $period): Collection
    {
        $created = collect();

        PeriodAggregate::query()
            ->where('accounting_period_id', $period->id)
            ->delete();

        $previousPeriod = AccountingPeriod::query()
            ->where('start_date', '<', $period->start_date)
            ->orderByDesc('start_date')
            ->first();

        $perAccount = DB::table('journal_entry_lines as jel')
            ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
            ->select('jel.account_id')
            ->selectRaw('SUM(jel.debit) as debit_total')
            ->selectRaw('SUM(jel.credit) as credit_total')
            ->where('je.accounting_period_id', $period->id)
            ->groupBy('jel.account_id')
            ->get();

        $perAccount->each(function ($row) use ($period, $previousPeriod, $created) {
            $opening = $this->retrieveOpeningBalance($previousPeriod, $row->account_id);
            $debit = (float) $row->debit_total;
            $credit = (float) $row->credit_total;

            $closing = $opening + $debit - $credit;

            $aggregate = PeriodAggregate::create([
                'accounting_period_id' => $period->id,
                'account_id' => $row->account_id,
                'dimension_hash' => 'root',
                'opening_balance' => round($opening, 4),
                'debit_total' => round($debit, 4),
                'credit_total' => round($credit, 4),
                'closing_balance' => round($closing, 4),
                'version' => 1,
                'calculated_at' => now(),
            ]);

            $created->push($aggregate);
        });

        return $created;
    }

    protected function retrieveOpeningBalance(?AccountingPeriod $previousPeriod, int $accountId): float
    {
        if (! $previousPeriod) {
            return 0.0;
        }

        $previousAggregate = PeriodAggregate::query()
            ->where('accounting_period_id', $previousPeriod->id)
            ->where('account_id', $accountId)
            ->where('dimension_hash', 'root')
            ->first();

        return $previousAggregate?->closing_balance ?? 0.0;
    }

    protected function entryIsBalanced(JournalEntry $entry): bool
    {
        $debit = $entry->lines->sum('debit');
        $credit = $entry->lines->sum('credit');

        return round($debit - $credit, 4) === 0.0;
    }

    protected function markStatus(AccountingPeriod $period, string $status): void
    {
        $period->forceFill(['status' => $status])->save();
    }

    protected function log(AccountingPeriod $period, string $event, string $severity, ?string $correlationId = null, array $payload = []): void
    {
        $record = AuditLog::query()->create([
            'accounting_period_id' => $period->id,
            'event' => $event,
            'severity' => $severity,
            'correlation_id' => $correlationId,
            'payload' => $payload,
            'emitted_at' => now(),
        ]);

        $context = $payload + [
            'severity' => $severity,
            'audit_log_id' => $record->id,
        ];

        if ($event === 'period.failed') {
            event(new PeriodFailed($period->fresh(), $payload['message'] ?? 'Period closing failed.', $correlationId, $context));

            return;
        }

        if (str_starts_with($event, 'period.')) {
            event(new PeriodStateChanged($period->fresh(), $event, $correlationId, $context));
        }
    }

    public function reopen(
        AccountingPeriod $period,
        ?int $actorId = null,
        ?string $reason = null,
        array $reversalEntryIds = [],
        ?string $correlationId = null
    ): AccountingPeriod {
        if (! in_array($period->status, [
            AccountingPeriod::STATUS_LOCKED,
            AccountingPeriod::STATUS_PUBLISHED,
        ], true)) {
            throw PeriodClosingException::cannotReopen($period);
        }

        DB::transaction(function () use ($period, $actorId, $reason, $reversalEntryIds, $correlationId) {
            if (! empty($reversalEntryIds)) {
                $entries = JournalEntry::query()
                    ->with('lines')
                    ->whereIn('id', $reversalEntryIds)
                    ->get();

                $belongsToPeriod = $entries->every(fn (JournalEntry $entry) => $entry->accounting_period_id === $period->id);

                if (! $belongsToPeriod) {
                    throw PeriodClosingException::reversalSourceMismatch($period);
                }

                $entries->each(function (JournalEntry $entry) use ($actorId, $correlationId) {
                    $this->createReversalEntry($entry, $actorId, $correlationId);
                });
            }

            $period->forceFill([
                'status' => AccountingPeriod::STATUS_OPEN,
                'reopened_at' => now(),
                'reopened_by' => $actorId,
                'notes' => trim($period->notes."\nReopened: ".($reason ?? '')),
            ])->save();

            $this->log($period, 'period.reopened', 'warning', $correlationId, [
                'actor_id' => $actorId,
                'reason' => $reason,
            ]);
        });

        return $period->refresh();
    }

    protected function createReversalEntry(JournalEntry $entry, ?int $actorId = null, ?string $correlationId = null): JournalEntry
    {
        $reversal = JournalEntry::create([
            'accounting_period_id' => $entry->accounting_period_id,
            'entry_number' => $entry->entry_number ? $entry->entry_number.'-REV' : null,
            'source_type' => $entry->source_type,
            'source_id' => $entry->source_id,
            'source_reference' => $entry->source_reference,
            'status' => 'posted',
            'is_reversal' => true,
            'reversed_entry_id' => $entry->id,
            'correlation_id' => $correlationId ?? $entry->correlation_id,
            'idempotency_key' => 'reversal-'.$entry->id.'-'.Str::uuid(),
            'posted_at' => now(),
            'metadata' => array_merge($entry->metadata ?? [], [
                'reversal_actor_id' => $actorId,
            ]),
        ]);

        foreach ($entry->lines as $line) {
            $reversal->lines()->create([
                'account_id' => $line->account_id,
                'line_number' => $line->line_number,
                'description' => 'Reversal of '.$line->description,
                'debit' => $line->credit,
                'credit' => $line->debit,
                'dimensions' => $line->dimensions,
                'metadata' => $line->metadata,
            ]);
        }

        $period = $entry->relationLoaded('period')
            ? $entry->period
            : AccountingPeriod::find($entry->accounting_period_id);

        $this->log($period, 'journal.reversed', 'warning', $correlationId, [
            'original_entry_id' => $entry->id,
            'reversal_entry_id' => $reversal->id,
            'actor_id' => $actorId,
        ]);

        event(new JournalEntryReversed($period->fresh(), $entry->fresh(), $reversal->fresh(), $actorId, $correlationId));

        return $reversal;
    }

    protected function carryForwardBalances(AccountingPeriod $period, Collection $aggregates, ?string $correlationId = null): AccountingPeriod
    {
        if ($aggregates->isEmpty()) {
            return $this->ensureNextPeriod($period, $correlationId);
        }

        $nextPeriod = $this->ensureNextPeriod($period, $correlationId);

        $aggregates->each(function (PeriodAggregate $aggregate) use ($nextPeriod) {
            PeriodAggregate::query()->updateOrCreate(
                [
                    'accounting_period_id' => $nextPeriod->id,
                    'account_id' => $aggregate->account_id,
                    'dimension_hash' => $aggregate->dimension_hash,
                ],
                [
                    'opening_balance' => $aggregate->closing_balance,
                    'debit_total' => 0,
                    'credit_total' => 0,
                    'closing_balance' => $aggregate->closing_balance,
                    'version' => 1,
                    'calculated_at' => null,
                    'dimensions' => $aggregate->dimensions,
                    'metadata' => $aggregate->metadata,
                ]
            );
        });

        $this->log($period, 'period.carry_forwarded', 'info', $correlationId, [
            'next_period_code' => $nextPeriod->period_code,
        ]);

        $this->log($nextPeriod, 'period.initialized', 'info', $correlationId, [
            'source_period_code' => $period->period_code,
        ]);

        return $nextPeriod;
    }

    protected function ensureNextPeriod(AccountingPeriod $currentPeriod, ?string $correlationId = null): AccountingPeriod
    {
        $startDate = Carbon::parse($currentPeriod->start_date);
        $endDate = Carbon::parse($currentPeriod->end_date);

        if ($currentPeriod->closure_type === 'monthly') {
            $startDate = $startDate->addMonthNoOverflow()->startOfMonth();
            $endDate = $startDate->copy()->endOfMonth();
        } else {
            $startDate = $endDate->copy()->addDay()->startOfDay();
            $endDate = $startDate->copy()->endOfDay();
        }

        $periodCode = $currentPeriod->closure_type === 'monthly'
            ? $startDate->format('Y-m')
            : $startDate->format('Y-m-d');

        return AccountingPeriod::query()->firstOrCreate(
            ['period_code' => $periodCode],
            [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'closure_type' => $currentPeriod->closure_type,
                'status' => AccountingPeriod::STATUS_OPEN,
                'correlation_id' => $correlationId,
                'notes' => sprintf('Auto-created from period %s', $currentPeriod->period_code),
            ]
        );
    }
}


