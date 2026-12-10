<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The bank account an officer is paid into. The bank, and with it the sort
 * code, is one of those kept in Settings.
 */
class StaffBankAccount extends Model
{
    protected $fillable = ['basic_information_ulid', 'bank_id', 'account_number'];

    public function staff(): BelongsTo
    {
        return $this->belongsTo(BasicInformation::class, 'basic_information_ulid', 'ulid');
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class);
    }
}
