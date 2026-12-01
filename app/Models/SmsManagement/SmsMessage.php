<?php

namespace App\Models\SmsManagement;

use App\Models\UserManagement\User;
use Database\Factories\SmsManagement\SmsMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One SMS sent through the gateway, and what became of it.
 */
#[Fillable(['user_id', 'recipient', 'purpose', 'message', 'provider_message_id', 'status', 'failure_code', 'failure_reason', 'delivered_at'])]
class SmsMessage extends Model
{
    /** @use HasFactory<SmsMessageFactory> */
    use HasFactory;

    public const QUEUED = 'queued';

    public const FAILED = 'failed';

    public const DELIVERED = 'delivered';

    /**
     * @var array<string, string>
     */
    protected $attributes = [
        'status' => self::QUEUED,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['delivered_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
