<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Where a subject sits in each program's prospectus: its year level and
     * semester (3 is the summer term). A subject can sit in different years
     * in different programs, so these belong to the program's link.
     */
    public function up(): void
    {
        Schema::table('program_subject', function (Blueprint $table) {
            $table->unsignedTinyInteger('year_level')->nullable()->after('subject_id');
            $table->unsignedTinyInteger('semester')->nullable()->after('year_level');
        });
    }

    public function down(): void
    {
        Schema::table('program_subject', function (Blueprint $table) {
            $table->dropColumn(['year_level', 'semester']);
        });
    }
};
