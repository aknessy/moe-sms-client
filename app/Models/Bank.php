<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A bank officers' pay may go into, with its sort code. Kept in Settings.
 */
class Bank extends Model
{
    protected $fillable = ['name', 'sort_code'];

    public function accounts(): HasMany
    {
        return $this->hasMany(StaffBankAccount::class);
    }
}
