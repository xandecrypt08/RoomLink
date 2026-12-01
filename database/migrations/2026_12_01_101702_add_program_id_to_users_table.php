<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A student's program, so User Accounts can list students by program.
     * Students whose department text is a program's code or name ("BSIT",
     * "Bachelor of Science in Information Technology") take that program.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('program_id')->nullable()->after('department')->constrained('programs')->nullOnDelete();
        });

        $programs = DB::table('programs')->get(['id', 'program_code', 'program_name']);
        $key = fn (?string $text): string => (string) preg_replace('/[^a-z0-9]/', '', strtolower((string) $text));

        DB::table('users')
            ->where('role', 'student')
            ->whereNotNull('department')
            ->orderBy('id')
            ->each(function (object $student) use ($programs, $key): void {
                $program = $programs->first(fn (object $program) => in_array($key($student->department), [$key($program->program_code), $key($program->program_name)], true));

                if ($program !== null) {
                    DB::table('users')->where('id', $student->id)->update(['program_id' => $program->id]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['program_id']);
            $table->dropColumn('program_id');
        });
    }
};
