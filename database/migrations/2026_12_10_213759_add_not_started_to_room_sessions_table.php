<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A class nobody started within the grace period is logged as not_started.
     * It has no start time; missed_start_at keeps the scheduled start that
     * passed. The unique index allows one such record per class per day.
     */
    public function up(): void
    {
        Schema::table('room_sessions', function (Blueprint $table) {
            $table->enum('status', ['active', 'ended', 'transferred', 'not_held', 'not_started'])
                ->default('active')
                ->change();

            $table->dateTime('started_at')->nullable()->change();
            $table->dateTime('missed_start_at')->nullable()->after('started_at');

            $table->unique(['missed_start_at', 'class_session_id']);
        });
    }

    public function down(): void
    {
        DB::table('room_sessions')->where('status', 'not_started')->delete();

        Schema::table('room_sessions', function (Blueprint $table) {
            $table->dropUnique(['missed_start_at', 'class_session_id']);
            $table->dropColumn('missed_start_at');
        });

        Schema::table('room_sessions', function (Blueprint $table) {
            $table->enum('status', ['active', 'ended', 'transferred', 'not_held'])
                ->default('active')
                ->change();

            $table->dateTime('started_at')->nullable(false)->change();
        });
    }
};
