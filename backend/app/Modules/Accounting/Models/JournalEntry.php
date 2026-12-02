<?php

namespace App\Modules\Accounting\Models;

use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JournalEntry extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'journal_id',
        'entry_number',
        'entry_date',
        'reference',
        'status',
        'source_type',
        'source_id',
        'reversed_entry_id',
        'total_debit',
        'total_credit',
        'posted_by',
        'posted_at',
    ];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'posted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $entry) {
            if ($entry->getOriginal('status') === 'posted') {
                // Only status transition to 'reversed' via reversal workflow is permitted
                $dirty = array_keys($entry->getDirty());
                if ($dirty !== ['status'] && $dirty !== ['status', 'updated_at']) {
                    throw new DomainException(
                        'Posted journal entries are immutable. Create a reversal entry instead.',
                        'JOURNAL_ENTRY_IMMUTABLE',
                        422,
                    );
                }
                if ($entry->status !== 'reversed') {
                    throw new DomainException(
                        'Posted journal entries cannot be edited. Create a reversal entry instead.',
                        'JOURNAL_ENTRY_IMMUTABLE',
                        422,
                    );
                }
            }
        });

        static::deleting(function (self $entry) {
            if ($entry->status !== 'draft') {
                throw new DomainException(
                    'Posted or reversed journal entries cannot be deleted.',
                    'JOURNAL_ENTRY_IMMUTABLE',
                    422,
                );
            }
        });
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class);
    }
}
