<?php

namespace App\Models;

use App\Support\Menu;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A staff member's request to be paid through another bank. It goes to the
 * head of Finance & Account, and the Administrator sees it too. Nothing is
 * written to the officer's account until one of them approves it.
 */
class BankAccountChange extends Model
{
    public const STATUSES = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'];

    protected $fillable = [
        'basic_information_ulid', 'from_bank_id', 'old_account_number',
        'to_bank_id', 'new_account_number', 'status',
        'requested_by', 'reviewed_by', 'reviewed_at',
    ];

    protected $casts = ['reviewed_at' => 'datetime'];

    public function staff(): BelongsTo
    {
        return $this->belongsTo(BasicInformation::class, 'basic_information_ulid', 'ulid');
    }

    public function fromBank(): BelongsTo
    {
        return $this->belongsTo(Bank::class, 'from_bank_id');
    }

    public function toBank(): BelongsTo
    {
        return $this->belongsTo(Bank::class, 'to_bank_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Whether this account may decide it: one of the two who keep accounts,
     * and not the person it is for — an administrator who asks for their own
     * account to move does not also sign it off.
     */
    public function mayBeDecidedBy(?User $user): bool
    {
        return $user !== null
            && Menu::mayKeepStaffAccounts($user)
            && $user->id !== $this->requested_by;
    }

    /** The head of Finance & Account and the Administrators, bar one account. */
    public static function approversExcept(?int $userId)
    {
        return User::query()
            ->where('is_active', 1)
            ->whereHas('roleRecord', fn ($q) => $q->whereIn('role', Menu::STAFF_ACCOUNTS_ROLES))
            ->when($userId !== null, fn ($q) => $q->where('id', '!=', $userId))
            ->get();
    }
}
