<?php

namespace App\Models\Domain\Accounting;

use App\Models\Domain\Sales\Invoice;
use App\Models\Domain\Sales\Receipt;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AccountingPeriod extends Model
{
    use HasFactory;

    public const STATUS_OPEN = 'open';
    public const STATUS_VALIDATING = 'validating';
    public const STATUS_AGGREGATING = 'aggregating';
    public const STATUS_LOCKED = 'locked';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_FAILED = 'failed';

    /**
     * {@inheritdoc}
     */
    protected $fillable = [
        'period_code',
        'start_date',
        'end_date',
        'closure_type',
        'status',
        'validated_at',
        'aggregated_at',
        'locked_at',
        'published_at',
        'reopened_at',
        'closed_by',
        'reopened_by',
        'correlation_id',
        'retry_count',
        'notes',
    ];

    /**
     * {@inheritdoc}
     */
    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'validated_at' => 'datetime',
        'aggregated_at' => 'datetime',
        'locked_at' => 'datetime',
        'published_at' => 'datetime',
        'reopened_at' => 'datetime',
        'retry_count' => 'integer',
    ];

    public function getRouteKeyName(): string
    {
        return 'period_code';
    }

    public function isClosable(): bool
    {
        return in_array($this->status, [
            self::STATUS_OPEN,
            self::STATUS_FAILED,
        ], true);
    }

    public function journalEntries(): HasMany
    {
        return $this->hasMany(JournalEntry::class);
    }

    public function journalEntryLines(): HasManyThrough
    {
        return $this->hasManyThrough(
            JournalEntryLine::class,
            JournalEntry::class
        );
    }

    public function periodAggregate(): HasOne
    {
        return $this->hasOne(PeriodAggregate::class)
            ->where('dimension_hash', 'root');
    }

    public function periodAggregates(): HasMany
    {
        return $this->hasMany(PeriodAggregate::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }
}
