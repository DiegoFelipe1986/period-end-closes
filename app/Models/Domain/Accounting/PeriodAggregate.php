<?php

namespace App\Models\Domain\Accounting;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PeriodAggregate extends Model
{
    use HasFactory;

    protected $fillable = [
        'accounting_period_id',
        'account_id',
        'dimension_hash',
        'opening_balance',
        'debit_total',
        'credit_total',
        'closing_balance',
        'version',
        'calculated_at',
        'dimensions',
        'metadata',
    ];

    protected $casts = [
        'opening_balance' => 'decimal:4',
        'debit_total' => 'decimal:4',
        'credit_total' => 'decimal:4',
        'closing_balance' => 'decimal:4',
        'version' => 'integer',
        'calculated_at' => 'datetime',
        'dimensions' => 'array',
        'metadata' => 'array',
    ];

    public function period(): BelongsTo
    {
        return $this->belongsTo(AccountingPeriod::class, 'accounting_period_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
