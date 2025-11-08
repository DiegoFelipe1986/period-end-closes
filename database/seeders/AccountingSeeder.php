<?php

namespace Database\Seeders;

use App\Models\Domain\Accounting\Account;
use App\Models\Domain\Accounting\AccountingPeriod;
use Illuminate\Database\Seeder;

class AccountingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $accounts = [
            [
                'code' => '1100',
                'name' => 'Cash and Cash Equivalents',
                'type' => 'asset',
                'requires_reconciliation' => true,
                'metadata' => ['description' => 'Main operating bank account'],
            ],
            [
                'code' => '1200',
                'name' => 'Accounts Receivable',
                'type' => 'asset',
                'requires_reconciliation' => true,
                'metadata' => ['description' => 'Invoices pending collection'],
            ],
            [
                'code' => '4100',
                'name' => 'Sales Revenue',
                'type' => 'income',
                'requires_reconciliation' => false,
                'metadata' => ['description' => 'Revenue from product sales'],
            ],
        ];

        foreach ($accounts as $data) {
            Account::query()->firstOrCreate(
                ['code' => $data['code']],
                $data
            );
        }

        $periodCode = now()->startOfMonth()->subMonth()->format('Y-m');

        AccountingPeriod::query()->firstOrCreate(
            ['period_code' => $periodCode],
            [
                'start_date' => now()->startOfMonth()->subMonth(),
                'end_date' => now()->startOfMonth()->subDay(),
                'closure_type' => 'monthly',
                'status' => AccountingPeriod::STATUS_OPEN,
                'notes' => 'Seeded period for testing the closing workflow.',
            ]
        );
    }
}
