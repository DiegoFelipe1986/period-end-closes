<?php

namespace Tests\Feature;

use App\Events\Accounting\JournalEntryReversed;
use App\Events\Accounting\PeriodStateChanged;
use App\Models\Domain\Accounting\AccountingPeriod;
use App\Models\Domain\Accounting\JournalEntry;
use App\Models\User;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\SalesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class PeriodClosingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(AccountingSeeder::class);
        $this->seed(SalesSeeder::class);
    }

    public function test_finance_controller_can_close_period_and_generate_aggregates(): void
    {
        Queue::fake();
        Event::fake();

        $user = User::factory()->create([
            'role' => User::ROLE_FINANCE_CONTROLLER,
        ]);

        $period = AccountingPeriod::query()->firstOrFail();

        $response = $this->actingAs($user)->postJson("/api/periods/{$period->period_code}/close", [
            'correlationId' => (string) Str::uuid(),
        ]);

        $response->assertOk();

        $period->refresh();

        $this->assertSame(AccountingPeriod::STATUS_PUBLISHED, $period->status);
        $this->assertNotNull($period->validated_at);
        $this->assertGreaterThan(0, $period->periodAggregates()->count());

        Event::assertDispatched(PeriodStateChanged::class, function (PeriodStateChanged $event) use ($period) {
            return $event->period->is($period) && $event->event === 'period.published';
        });
    }

    public function test_finance_approver_can_reopen_period_and_create_reversal_entries(): void
    {
        Queue::fake();
        Event::fake();

        $controller = User::factory()->create([
            'role' => User::ROLE_FINANCE_CONTROLLER,
        ]);

        $approver = User::factory()->create([
            'role' => User::ROLE_FINANCE_APPROVER,
        ]);

        $period = AccountingPeriod::query()->firstOrFail();

        $closeResponse = $this->actingAs($controller)->postJson("/api/periods/{$period->period_code}/close", [
            'correlationId' => (string) Str::uuid(),
        ]);

        $closeResponse->assertOk();

        $period->refresh();
        $originalEntry = $period->journalEntries()->firstOrFail();

        $response = $this->actingAs($approver)->postJson("/api/periods/{$period->period_code}/reopen", [
            'reason' => 'Late adjustment',
            'reversal_entry_ids' => [$originalEntry->id],
            'correlationId' => (string) Str::uuid(),
        ]);

        $response->assertOk();

        $period->refresh();

        $this->assertSame(AccountingPeriod::STATUS_OPEN, $period->status);
        $this->assertNotNull($period->reopened_at);

        $reversal = JournalEntry::query()
            ->where('reversed_entry_id', $originalEntry->id)
            ->first();

        $this->assertNotNull($reversal);
        $this->assertTrue($reversal->is_reversal);

        Event::assertDispatched(JournalEntryReversed::class, function (JournalEntryReversed $event) use ($originalEntry, $reversal) {
            return $event->originalEntry->is($originalEntry) && $event->reversalEntry->is($reversal);
        });
    }

    public function test_analyst_cannot_close_period(): void
    {
        $analyst = User::factory()->create([
            'role' => User::ROLE_ANALYST,
        ]);

        $period = AccountingPeriod::query()->firstOrFail();

        $response = $this->actingAs($analyst)->postJson("/api/periods/{$period->period_code}/close");

        $response->assertStatus(403);
    }
}
