<?php

namespace App\Services\Sales;

use App\Models\Domain\Accounting\Account;
use App\Models\Domain\Accounting\AccountingPeriod;
use App\Models\Domain\Accounting\JournalEntry;
use App\Models\Domain\Accounting\JournalEntryLine;
use App\Models\Domain\Sales\Invoice;
use App\Models\Domain\Sales\Receipt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Console\Style\SymfonyStyle;

class SalesSyncService
{
    public function sync(?string $periodCode = null, bool $force = false, ?SymfonyStyle $output = null): bool
    {
        $period = $this->resolvePeriod($periodCode);

        if (! $period) {
            $output?->warning('No accounting period found to sync.');
            return false;
        }

        $output?->writeln("Syncing period {$period->period_code}");

        DB::transaction(function () use ($period, $force, $output) {
            $this->syncInvoices($period, $force, $output);
            $this->syncReceipts($period, $force, $output);
        });

        return true;
    }

    protected function resolvePeriod(?string $periodCode): ?AccountingPeriod
    {
        if ($periodCode) {
            return AccountingPeriod::query()->where('period_code', $periodCode)->first();
        }

        return AccountingPeriod::query()
            ->orderByDesc('start_date')
            ->first();
    }

    protected function syncInvoices(AccountingPeriod $period, bool $force, ?SymfonyStyle $output = null): void
    {
        $this->attachPendingInvoicesToPeriod($period, $output);

        $receivable = $this->findAccount('1200');
        $revenue = $this->findAccount('4100');

        Invoice::query()
            ->where('accounting_period_id', $period->id)
            ->each(function (Invoice $invoice) use ($period, $force, $receivable, $revenue, $output) {
                $idempotencyKey = 'invoice-'.$invoice->invoice_number;

                if (! $force && JournalEntry::query()->where('idempotency_key', $idempotencyKey)->exists()) {
                    $output?->writeln("Skipping invoice {$invoice->invoice_number} (already posted)");
                    return;
                }

                $entry = JournalEntry::query()->updateOrCreate(
                    ['idempotency_key' => $idempotencyKey],
                    [
                        'accounting_period_id' => $period->id,
                        'entry_number' => 'JE-INV-'.$invoice->invoice_number,
                        'source_type' => Invoice::class,
                        'source_id' => (string) $invoice->id,
                        'source_reference' => $invoice->invoice_number,
                        'status' => 'posted',
                        'correlation_id' => $invoice->correlation_id ?? (string) Str::uuid(),
                        'posted_at' => $invoice->issue_date,
                    ]
                );

                $entry->lines()->delete();

                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $receivable->id,
                    'line_number' => 1,
                    'description' => 'Invoice receivable',
                    'debit' => $invoice->total_amount,
                    'credit' => 0,
                ]);

                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $revenue->id,
                    'line_number' => 2,
                    'description' => 'Invoice revenue',
                    'debit' => 0,
                    'credit' => $invoice->total_amount,
                ]);

                $output?->writeln("Invoice {$invoice->invoice_number} posted as {$entry->entry_number}");
            });
    }

    protected function attachPendingInvoicesToPeriod(AccountingPeriod $period, ?SymfonyStyle $output = null): void
    {
        Invoice::query()
            ->whereNull('accounting_period_id')
            ->whereBetween('issue_date', [$period->start_date, $period->end_date])
            ->update(['accounting_period_id' => $period->id]);

        $output?->writeln('Linked outstanding invoices to accounting period.');
    }

    protected function syncReceipts(AccountingPeriod $period, bool $force, ?SymfonyStyle $output = null): void
    {
        $this->attachPendingReceiptsToPeriod($period, $output);

        $receivable = $this->findAccount('1200');
        $cash = $this->findAccount('1100');

        Receipt::query()
            ->where('accounting_period_id', $period->id)
            ->each(function (Receipt $receipt) use ($period, $force, $receivable, $cash, $output) {
                $idempotencyKey = 'receipt-'.$receipt->receipt_number;

                if (! $force && JournalEntry::query()->where('idempotency_key', $idempotencyKey)->exists()) {
                    $output?->writeln("Skipping receipt {$receipt->receipt_number} (already posted)");
                    return;
                }

                $entry = JournalEntry::query()->updateOrCreate(
                    ['idempotency_key' => $idempotencyKey],
                    [
                        'accounting_period_id' => $period->id,
                        'entry_number' => 'JE-RCPT-'.$receipt->receipt_number,
                        'source_type' => Receipt::class,
                        'source_id' => (string) $receipt->id,
                        'source_reference' => $receipt->receipt_number,
                        'status' => 'posted',
                        'correlation_id' => $receipt->correlation_id ?? (string) Str::uuid(),
                        'posted_at' => $receipt->payment_date,
                    ]
                );

                $entry->lines()->delete();

                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $cash->id,
                    'line_number' => 1,
                    'description' => 'Receipt cash',
                    'debit' => $receipt->amount,
                    'credit' => 0,
                ]);

                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $receivable->id,
                    'line_number' => 2,
                    'description' => 'Receipt applied to invoice',
                    'debit' => 0,
                    'credit' => $receipt->amount,
                ]);

                $output?->writeln("Receipt {$receipt->receipt_number} posted as {$entry->entry_number}");
            });
    }

    protected function attachPendingReceiptsToPeriod(AccountingPeriod $period, ?SymfonyStyle $output = null): void
    {
        Receipt::query()
            ->whereNull('accounting_period_id')
            ->whereBetween('payment_date', [$period->start_date, $period->end_date])
            ->update(['accounting_period_id' => $period->id]);

        $output?->writeln('Linked outstanding receipts to accounting period.');
    }

    protected function findAccount(string $code): Account
    {
        return Account::query()->where('code', $code)->firstOrFail();
    }
}
