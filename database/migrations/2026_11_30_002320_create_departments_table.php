<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The faculty units of each college, such as the BSIT Unit Faculty of the
     * College of Arts and Sciences, optionally in a group within the college
     * (the College of Education has Elementary and Secondary Education Faculty).
     */
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('college_id')->constrained('colleges')->cascadeOnDelete();
            $table->string('department_group', 100)->nullable();
            $table->string('department_name', 150);
            $table->timestamps();

            $table->unique(['college_id', 'department_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('departments');
    }
};
