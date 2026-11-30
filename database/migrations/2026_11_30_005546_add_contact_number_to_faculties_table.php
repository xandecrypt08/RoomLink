<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Faculty records keep a contact number, shown to students in the
     * Faculty Locator. Numbers already on linked accounts are copied over.
     */
    public function up(): void
    {
        Schema::table('faculties', function (Blueprint $table) {
            $table->string('contact_number', 30)->nullable()->after('email');
        });

        DB::table('faculties')
            ->whereNotNull('user_id')
            ->orderBy('id')
            ->each(function (object $faculty): void {
                $number = DB::table('users')->where('id', $faculty->user_id)->value('contact_number');

                if (filled($number)) {
                    DB::table('faculties')->where('id', $faculty->id)->update(['contact_number' => $number]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('faculties', function (Blueprint $table) {
            $table->dropColumn('contact_number');
        });
    }
};
