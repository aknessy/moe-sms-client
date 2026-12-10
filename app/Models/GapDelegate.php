<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An officer a department head — HOD GAP or HOD Finance & Account — has
 * designated a Registry Officer: they work alongside the head but cannot sign
 * or approve on their behalf.
 */
class GapDelegate extends Model
{
    /** The role a designated officer holds while they are one. */
    public const ROLE = 'Registry Officer';

    protected $fillable = ['basic_information_ulid', 'designated_by', 'previous_role_id'];

    public function staff(): BelongsTo
    {
        return $this->belongsTo(BasicInformation::class, 'basic_information_ulid', 'ulid');
    }

    /** Whether this account is a designated delegate (and still holds the role). */
    public static function holds(?User $user): bool
    {
        return $user?->basic_information_ulid !== null
            && $user->actual_role === self::ROLE
            && static::where('basic_information_ulid', $user->basic_information_ulid)->exists();
    }

    /**
     * The role of the head this account acts alongside: 'HOD GAP', 'HOD Finance
     * & Account', or null where they are not a delegate. Read off whoever
     * designated them, so it follows the head rather than being stored twice.
     */
    public static function headRoleOf(?User $user): ?string
    {
        if (! self::holds($user)) {
            return null;
        }

        $designator = static::where('basic_information_ulid', $user->basic_information_ulid)->value('designated_by');

        return User::where('basic_information_ulid', $designator)->first()?->actual_role;
    }
}
