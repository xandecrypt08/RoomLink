<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

return new class extends Migration
{
    /**
     * Every faculty member has a login account linked to their faculty
     * record, and starts with their last name as the password, exactly as
     * written. Records without an account get one (when they have an email
     * no other account uses); then every faculty account's password is set
     * to its last name. They change it in My Profile.
     */
    public function up(): void
    {
        DB::table('faculties')
            ->whereNull('user_id')
            ->orderBy('id')
            ->each(function (object $faculty): void {
                $accountId = DB::table('users')
                    ->where('role', 'faculty')
                    ->where('employee_student_id', $faculty->employee_id)
                    ->whereNotIn('id', DB::table('faculties')->whereNotNull('user_id')->select('user_id'))
                    ->value('id');

                if ($accountId === null) {
                    $taken = blank($faculty->email) || DB::table('users')
                        ->where('email', $faculty->email)
                        ->orWhere('employee_student_id', $faculty->employee_id)
                        ->exists();

                    if ($taken) {
                        return;
                    }

                    $accountId = DB::table('users')->insertGetId([
                        'employee_student_id' => $faculty->employee_id,
                        'first_name' => $faculty->first_name,
                        'middle_name' => $faculty->middle_name,
                        'last_name' => $faculty->last_name,
                        'email' => $faculty->email,
                        'contact_number' => $faculty->contact_number,
                        'department' => $faculty->department,
                        'role' => 'faculty',
                        'is_active' => true,
                        'password' => '',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                DB::table('faculties')->where('id', $faculty->id)->update(['user_id' => $accountId]);
            });

        DB::table('users')
            ->where('role', 'faculty')
            ->orderBy('id')
            ->each(function (object $user): void {
                DB::table('users')->where('id', $user->id)->update(['password' => Hash::make($user->last_name)]);
            });
    }

    /**
     * The old passwords can't be brought back, and the accounts are kept.
     */
    public function down(): void
    {
        //
    }
};
