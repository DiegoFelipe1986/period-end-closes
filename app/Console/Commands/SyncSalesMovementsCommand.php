<?php

namespace App\Console\Commands;

use App\Services\Sales\SalesSyncService;
use Illuminate\Console\Command;

class SyncSalesMovementsCommand extends Command
{
    protected $signature = 'sales:sync {period_code?} {--force : Force reprocessing even if idempotency keys exist}';

    protected $description = 'Sync invoices and receipts from Sales into Accounting journal entries';

    public function handle(SalesSyncService $service): int
    {
        $periodCode = $this->argument('period_code');
        $force = (bool) $this->option('force');

        $this->info('Starting Sales → Accounting sync');

        $result = $service->sync($periodCode, $force, $this->getOutput());

        $this->info('Sync completed');

        return $result ? Command::SUCCESS : Command::FAILURE;
    }
}
