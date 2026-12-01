<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Store every Tanzanian mobile number in one form, 255712345678, whether it was typed 0712345678, +255712345678 or
     * 712345678. Nothing is changed when two accounts, or two members of a group, would end up with the same number: the
     * migration stops and names them, so that nobody is merged by accident.
     */
    public function up(): void
    {
        $canonical = function (?string $phone): ?string {
            if ($phone === null) {
                return null;
            }

            $digits = preg_replace('/\D/', '', $phone) ?? '';
            $digits = str_starts_with($digits, '00255') ? substr($digits, 2) : $digits;

            return preg_match('/^(?:255|0)?([67][0-9]{8})$/', $digits, $match) === 1 ? '255'.$match[1] : $phone;
        };

        $clashes = [];

        foreach (DB::table('users')->get(['id', 'phone_number']) as $user) {
            $clashes['users'][$canonical($user->phone_number)][] = $user->id;
        }

        foreach (DB::table('group_members')->get(['id', 'group_id', 'phone_number']) as $member) {
            $clashes['group_members'][$member->group_id.'|'.$canonical($member->phone_number)][] = $member->id;
        }

        foreach ($clashes as $table => $numbers) {
            foreach ($numbers as $number => $ids) {
                if (count($ids) > 1) {
                    throw new RuntimeException("Phone number {$number} would be shared by {$table} ids ".implode(', ', $ids).'. Fix these records, then run the migration again.');
                }
            }
        }

        foreach (['users' => 'phone_number', 'group_members' => 'phone_number', 'payment_transactions' => 'phone_number'] as $table => $column) {
            DB::table($table)->whereNotNull($column)->orderBy('id')->each(function (object $row) use ($table, $column, $canonical): void {
                $new = $canonical($row->{$column});

                if ($new !== $row->{$column}) {
                    DB::table($table)->where('id', $row->id)->update([$column => $new]);
                }
            });
        }
    }

    public function down(): void {}
};
