<?php

namespace App\Models\Domain\Accounting;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JournalEntry extends Model
{
    use HasFactory;

    protected $fillable = [
        'accounting_period_id',
        'entry_number',
        'source_type',
        'source_id',
        'source_reference',
        'status',
        'is_reversal',
        'reversed_entry_id',
        'correlation_id',
        'idempotency_key',
        'posted_at',
        'metadata',
    ];

    protected $casts = [
        'is_reversal' => 'boolean',
        'posted_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function period(): BelongsTo
    {
        return $this->belongsTo(AccountingPeriod::class, 'accounting_period_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class);
    }

    public function reversedEntry(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_entry_id');
    }
}
