<?php

namespace App\Models\ShareManagement;

use App\Models\UserManagement\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who did what to a share out, and when.
 */
#[Fillable(['share_out_id', 'user_id', 'action', 'note'])]
class ShareOutEvent extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
