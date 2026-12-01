<?php

namespace App\Models\UserManagement;

use Database\Factories\UserManagement\PhoneVerificationCodeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A one-time code sent by SMS to confirm that a phone number belongs to the person who gave it.
 */
#[Fillable(['user_id', 'phone_number', 'code_hash', 'attempts', 'expires_at', 'used_at'])]
class PhoneVerificationCode extends Model
{
    /** @use HasFactory<PhoneVerificationCodeFactory> */
    use HasFactory;

    /** Minutes a code stays valid. */
    public const LIFETIME = 10;

    /** Wrong guesses allowed before a code is useless. */
    public const MAX_ATTEMPTS = 2;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
