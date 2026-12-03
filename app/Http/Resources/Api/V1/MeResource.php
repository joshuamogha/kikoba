<?php

namespace App\Http\Resources\Api\V1;

use App\Models\UserManagement\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class MeResource extends JsonResource
{
    /**
     * The signed in person, as the mobile app shows them.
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
            'phone_verified' => $this->hasVerifiedPhone(),
            'email' => $this->email,
            'email_verified' => $this->hasVerifiedEmail(),
        ];
    }
}
