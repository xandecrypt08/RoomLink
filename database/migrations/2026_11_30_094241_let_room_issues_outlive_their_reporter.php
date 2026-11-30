<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Deleting a deactivated account keeps the issues it reported; they are
     * shown as reported by a removed account.
     */
    public function up(): void
    {
        Schema::table('room_issues', function (Blueprint $table) {
            $table->dropForeign(['reported_by']);
        });

        Schema::table('room_issues', function (Blueprint $table) {
            $table->foreignId('reported_by')->nullable()->change();
            $table->foreign('reported_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('room_issues', function (Blueprint $table) {
            $table->dropForeign(['reported_by']);
        });

        Schema::table('room_issues', function (Blueprint $table) {
            $table->foreignId('reported_by')->nullable(false)->change();
            $table->foreign('reported_by')->references('id')->on('users')->restrictOnDelete();
        });
    }
};
