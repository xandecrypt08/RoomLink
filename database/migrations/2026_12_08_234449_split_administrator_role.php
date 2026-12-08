<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The administrator role is split in two: the Super Administrator, who
     * administers the whole system, and College Administrators, who manage
     * only their own college. Every existing administrator becomes a Super
     * Administrator, so no one loses access.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->change();
        });

        DB::table('users')->where('role', 'admin')->update(['role' => 'super_admin']);

        Schema::table('users', function (Blueprint $table) {
            // Required for a College Administrator; empty for everyone else.
            $table->foreignId('college_id')->nullable()->after('role')->constrained('colleges')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['college_id']);
            $table->dropColumn('college_id');
        });

        DB::table('users')->whereIn('role', ['super_admin', 'college_admin'])->update(['role' => 'admin']);

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'faculty', 'student'])->change();
        });
    }
};
