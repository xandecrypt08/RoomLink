<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            // Capacity is optional; an empty one means not known yet.
            $table->unsignedInteger('capacity')->nullable()->default(null)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('rooms')->whereNull('capacity')->update(['capacity' => 0]);

        Schema::table('rooms', function (Blueprint $table) {
            $table->unsignedInteger('capacity')->nullable(false)->default(0)->change();
        });
    }
};
