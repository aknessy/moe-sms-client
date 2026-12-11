<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One cell of a salary structure: the annual basic salary at a grade level
 * and step.
 */
class SalaryScale extends Model
{
    protected $fillable = ['salary_structure_id', 'grade_level', 'step', 'annual_basic'];

    protected $casts = ['annual_basic' => 'decimal:2'];

    public function structure(): BelongsTo
    {
        return $this->belongsTo(SalaryStructure::class, 'salary_structure_id');
    }
}
