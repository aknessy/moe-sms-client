<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What one kind of allowance is worth a year at one grade level. */
class Allowance extends Model
{
    protected $fillable = ['type', 'grade_level', 'amount', 'created_by'];

    protected function casts(): array
    {
        return ['grade_level' => 'integer', 'amount' => 'decimal:2'];
    }
}
