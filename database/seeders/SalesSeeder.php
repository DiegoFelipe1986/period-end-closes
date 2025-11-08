<?php

namespace Database\Seeders;

use App\Models\Domain\Accounting\Account;
use App\Models\Domain\Accounting\AccountingPeriod;
use App\Models\Domain\Accounting\JournalEntry;
use App\Models\Domain\Accounting\JournalEntryLine;
use App\Models\Domain\Sales\Customer;
use App\Models\Domain\Sales\Invoice;
use App\Models\Domain\Sales\Receipt;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class SalesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $period = AccountingPeriod::query()->latest('start_date')->first();

        if (! $period) {
            $this->command?->warn('No accounting period found. Run AccountingSeeder first.');
            return;
        }

        $receivableAccount = Account::query()->where('code', '1200')->first();
        $revenueAccount = Account::query()->where('code', '4100')->first();
        $cashAccount = Account::query()->where('code', '1100')->first();

        if (! $receivableAccount || ! $revenueAccount || ! $cashAccount) {
            $this->command?->warn('Required accounting accounts not found. Run AccountingSeeder first.');
            return;
        }

        $customer = Customer::query()->firstOrCreate(
            ['customer_number' => 'CUST-1001'],
            [
                'name' => 'Acme Corporation',
                'email' => 'billing@acme.test',
                'currency' => 'USD',
            ]
        );

        $invoice = Invoice::query()->firstOrCreate(
            ['invoice_number' => 'INV-2025-0001'],
            [
                'issue_date' => $period->start_date->copy()->addDays(5),
                'due_date' => $period->start_date->copy()->addDays(35),
                'customer_id' => $customer->id,
                'total_amount' => 1250,
                'currency' => 'USD',
                'accounting_period_id' => $period->id,
                'status' => 'issued',
                'correlation_id' => (string) Str::uuid(),
            ]
        );

        $invoiceEntry = JournalEntry::query()->firstOrCreate(
            ['idempotency_key' => 'invoice-'.$invoice->invoice_number],
            [
                'accounting_period_id' => $period->id,
                'entry_number' => 'JE-INV-'.$invoice->invoice_number,
                'source_type' => Invoice::class,
                'source_id' => (string) $invoice->id,
                'source_reference' => $invoice->invoice_number,
                'status' => 'posted',
                'correlation_id' => $invoice->correlation_id,
                'posted_at' => $invoice->issue_date,
            ]
        );

        if ($invoiceEntry->wasRecentlyCreated) {
            JournalEntryLine::query()->create([
                'journal_entry_id' => $invoiceEntry->id,
                'account_id' => $receivableAccount->id,
                'line_number' => 1,
                'description' => 'Invoice receivable',
                'debit' => $invoice->total_amount,
                'credit' => 0,
            ]);

            JournalEntryLine::query()->create([
                'journal_entry_id' => $invoiceEntry->id,
                'account_id' => $revenueAccount->id,
                'line_number' => 2,
                'description' => 'Invoice revenue',
                'debit' => 0,
                'credit' => $invoice->total_amount,
            ]);
        }

        $receipt = Receipt::query()->firstOrCreate(
            ['receipt_number' => 'RCPT-2025-0001'],
            [
                'payment_date' => $period->start_date->copy()->addDays(20),
                'amount' => 1250,
                'currency' => 'USD',
                'invoice_id' => $invoice->id,
                'accounting_period_id' => $period->id,
                'status' => 'received',
                'correlation_id' => (string) Str::uuid(),
            ]
        );

        $receiptEntry = JournalEntry::query()->firstOrCreate(
            ['idempotency_key' => 'receipt-'.$receipt->receipt_number],
            [
                'accounting_period_id' => $period->id,
                'entry_number' => 'JE-RCPT-'.$receipt->receipt_number,
                'source_type' => Receipt::class,
                'source_id' => (string) $receipt->id,
                'source_reference' => $receipt->receipt_number,
                'status' => 'posted',
                'correlation_id' => $receipt->correlation_id,
                'posted_at' => $receipt->payment_date,
            ]
        );

        if ($receiptEntry->wasRecentlyCreated) {
            JournalEntryLine::query()->create([
                'journal_entry_id' => $receiptEntry->id,
                'account_id' => $cashAccount->id,
                'line_number' => 1,
                'description' => 'Receipt cash',
                'debit' => $receipt->amount,
                'credit' => 0,
            ]);

            JournalEntryLine::query()->create([
                'journal_entry_id' => $receiptEntry->id,
                'account_id' => $receivableAccount->id,
                'line_number' => 2,
                'description' => 'Receipt applied to invoice',
                'debit' => 0,
                'credit' => $receipt->amount,
            ]);
        }
    }
}
