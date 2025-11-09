# Period-End Accounting Closure

Laravel implementation of the “Period-End Closing (Sales → Accounting)” challenge. The system automates the monthly closing workflow, synchronizes Sales movements, enforces a state machine (Validate → Aggregate → Lock → Publish), supports controlled reopening, reporting, and observability.

## Requirements

- PHP 8.2+
- Composer 2.x
- PostgreSQL 13+
- Optional: Redis (for async queues)
- `jq` (required by the demo script)

## Quick Setup

```bash
composer install
cp .env.example .env
php artisan key:generate
# Update PostgreSQL credentials in .env
php artisan migrate --seed
```

Seeders provide:
- Accounting period `2025-10`
- Chart of accounts (1100 Cash, 1200 A/R, 4100 Revenue)
- Example invoice & receipt
- Users:
  - `test@example.com` (finance controller)
  - `approver@example.com` (finance approver)
  - password: `password`

## Interactive Demo (recommended)

With `php artisan serve` running at `http://127.0.0.1:8000`, execute:

```bash
./scripts/demo_workflow.sh
```

The script guides you through:
1. `php artisan sales:sync`
2. POST `/api/periods/{period}/close`
3. GET `/api/periods/{period}/report`
4. POST `/api/periods/{period}/reopen`

It pauses between steps and aborts if the period does not reach the expected status.

## Manual Endpoint Walkthrough

```bash
# 1. Ingest/incrementally sync Sales movements
php artisan sales:sync

# 2. Close the period (finance controller role)
curl -u test@example.com:password \
  -H "Accept: application/json" \
  -X POST http://127.0.0.1:8000/api/periods/2025-10/close

# 3. Retrieve the trial balance report
curl -u test@example.com:password \
  -H "Accept: application/json" \
  http://127.0.0.1:8000/api/periods/2025-10/report

# 4. Reopen the period (finance approver role)
curl -u approver@example.com:password \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"reason":"Late adjustment"}' \
  -X POST http://127.0.0.1:8000/api/periods/2025-10/reopen
```

Authentication is Basic Auth plus the `role` middleware. `/api` routes are exempt from CSRF to ease CLI testing.

## Architecture Overview

- `SalesSyncService`: idempotent ingestion of invoices/receipts into immutable journal entries
- `PeriodClosingService`: validates → aggregates → locks → publishes, carries balances forward, and supports controlled reopening
- `period_aggregates`: materialized balances per account/dimension
- `audit_logs`: append-only audit trail; events dispatched for metrics/notifications
- Security: role-based access (`EnsureRole`), controller vs approver flows

## Automated Tests

```bash
php artisan test
```

Feature coverage:
- Successful closing and aggregate creation
- Controlled reopening with reversal entries
- Role enforcement for protected endpoints

## Environment Variables

- `NOTIFICATIONS_ENDPOINT`: optional external service for notifications listener
- `DB_*`: PostgreSQL connection settings
- `QUEUE_CONNECTION`: defaults to `sync`; switch to `database` + run `php artisan queue:work` for async listeners

## Utilities

- `scripts/demo_workflow.sh`: interactive, end-to-end walkthrough

## Next Steps (optional)

- Add design docs & diagrams under `docs/`
- Provide Docker/CI pipelines if required
- Extend listeners to push metrics (Prometheus/Grafana) or real notification channels
