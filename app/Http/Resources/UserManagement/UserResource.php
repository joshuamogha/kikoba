<?php

namespace App\Http\Resources\UserManagement;

use App\Models\UserManagement\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * A user as the platform admin's Users list shows them. Expects the groups_count aggregate to be loaded.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'initials' => $this->initials(),
            'phone' => $this->phone_number,
            'email' => $this->email,
            'email_verified' => $this->hasVerifiedEmail(),
            'phone_verified' => $this->hasVerifiedPhone(),
            'groups_count' => (int) $this->group_members_count,
            'is_active' => $this->canSignIn(),
            'last_login' => $this->last_login_at?->diffForHumans(),
            // An email that is there but not verified can be verified or sent a new link.
            // A phone number that is not verified can be verified, or sent a new code.
            'can_verify_phone' => ! $this->hasVerifiedPhone(),
            'can_verify_email' => $this->email !== null && ! $this->hasVerifiedEmail(),
        ];
    }
}
