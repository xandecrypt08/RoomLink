<?php

use App\Models\Faculty;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Linked accounts take their details from the faculty record from now on.
        Faculty::query()->whereNotNull('user_id')->each(fn (Faculty $faculty) => $faculty->syncAccount());
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The copied details are kept.
    }
};
