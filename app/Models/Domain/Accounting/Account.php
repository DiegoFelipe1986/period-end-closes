<?php

namespace App\Models\Domain\Accounting;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    use HasFactory;

    /**
     * {@inheritdoc}
     */
    protected $fillable = [
        'code',
        'name',
        'type',
        'currency_code',
        'is_active',
        'requires_reconciliation',
        'metadata',
    ];

    /**
     * {@inheritdoc}
     */
    protected $casts = [
        'is_active' => 'boolean',
        'requires_reconciliation' => 'boolean',
        'metadata' => 'array',
    ];

    public function journalEntryLines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class);
    }

    public function periodAggregates(): HasMany
    {
        return $this->hasMany(PeriodAggregate::class);
    }
}
