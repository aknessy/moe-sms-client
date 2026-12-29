<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * A named salary scale: the annual basic salary at each grade level and step.
 * One is current; the rest are kept so it can be switched back.
 */
class SalaryStructure extends Model
{
    /** The steps within a grade level. */
    public const STEPS = 15;

    /** Grade levels the salary scale has no row for. */
    public const SKIPPED_GRADE_LEVELS = [11];

    /**
     * The grade levels a salary scale is set for: the officer's range, less
     * the ones that do not exist on the scale.
     *
     * @return array<int, int>
     */
    public static function gradeLevels(): array
    {
        return array_values(array_diff(
            range(BasicInformation::GRADE_LEVELS[0], BasicInformation::GRADE_LEVELS[1]),
            self::SKIPPED_GRADE_LEVELS,
        ));
    }

    protected $fillable = ['name', 'effective_from', 'description', 'is_current', 'made_current_at', 'created_by'];

    protected $casts = [
        'effective_from' => 'date',
        'is_current' => 'boolean',
        'made_current_at' => 'datetime',
    ];

    public function scales(): HasMany
    {
        return $this->hasMany(SalaryScale::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The structure pay is worked out against now, if one has been set. */
    public static function current(): ?self
    {
        return static::where('is_current', true)->first();
    }

    /** Make this the current structure, and no other. */
    public function makeCurrent(): void
    {
        DB::transaction(function () {
            static::where('is_current', true)->update(['is_current' => false]);

            $this->update(['is_current' => true, 'made_current_at' => now()]);
        });
    }

    /**
     * What it covers, at a glance: how many grade levels and steps are filled
     * in, and the lowest and highest annual basic.
     *
     * @return array{cells: int, grade_from: ?int, grade_to: ?int, steps: int, lowest: ?string, highest: ?string}
     */
    public function summary(): array
    {
        $scales = $this->scales()->get();

        return [
            'cells' => $scales->count(),
            'grade_from' => $scales->min('grade_level'),
            'grade_to' => $scales->max('grade_level'),
            'steps' => $scales->pluck('step')->unique()->count(),
            'lowest' => $scales->min('annual_basic'),
            'highest' => $scales->max('annual_basic'),
        ];
    }
}
