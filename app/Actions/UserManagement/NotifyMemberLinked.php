<?php

namespace App\Actions\UserManagement;

use App\Actions\SmsManagement\SendSms;
use App\Models\SettingManagement\SiteSetting;
use App\Models\UserManagement\GroupMember;
use Illuminate\Support\Str;

class NotifyMemberLinked
{
    public function __construct(private SendSms $sendSms) {}

    /**
     * Text the person whose account was connected to a membership, so they know they can sign in and see the group. The SMS goes
     * through the queue, so a gateway problem never affects the link itself. Nothing is sent for a member without an account.
     */
    public function handle(GroupMember $member): void
    {
        $user = $member->user;

        if ($user === null || $user->phone_number === null) {
            return;
        }

        $site = Str::limit((string) SiteSetting::current()->get('name'), 20, '');
        $first = Str::limit(Str::before(trim($member->name), ' '), 20, '');
        $group = Str::limit($member->group->name, 40, '');

        $this->sendSms->queue(
            $user->phone_number,
            "{$site}: Hello {$first}, you have been added to {$group} as member {$member->member_number}. Sign in to see your contributions: ".route('login'),
            'member_linked',
            $user,
        );
    }
}
