<?php

namespace App\Modules\Accounting\Models;

use App\Core\Shared\Exceptions\DomainException;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalEntryLine extends Model
{
    use HasUuids;

    protected $fillable = [
        'journal_entry_id',
        'account_id',
        'contact_id',
        'description',
        'debit',
        'credit',
        'cost_center',
        'reconciled',
    ];

    protected function casts(): array
    {
        return ['reconciled' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $line) {
            $entry = $line->entry;
            if ($entry && $entry->status !== 'draft') {
                $dirty = array_keys($line->getDirty());
                if ($dirty !== ['reconciled'] && $dirty !== ['reconciled', 'updated_at']) {
                    throw new DomainException(
                        'Lines belonging to a posted journal entry are immutable.',
                        'JOURNAL_ENTRY_IMMUTABLE',
                        422,
                    );
                }
            }
        });

        static::deleting(function (self $line) {
            $entry = $line->entry;
            if ($entry && $entry->status !== 'draft') {
                throw new DomainException(
                    'Lines belonging to a posted journal entry cannot be deleted.',
                    'JOURNAL_ENTRY_IMMUTABLE',
                    422,
                );
            }
        });
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}
