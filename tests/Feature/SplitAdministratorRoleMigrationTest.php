<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SplitAdministratorRoleMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_administrator_becomes_a_super_administrator(): void
    {
        $migration = $this->migration();

        // Back to the single administrator role.
        $migration->down();
        $this->assertFalse(Schema::hasColumn('users', 'college_id'));

        $administrator = $this->insertAccount('ADM001', 'admin');
        $faculty = $this->insertAccount('FAC001', 'faculty');
        $student = $this->insertAccount('2401001', 'student');

        $migration->up();

        $this->assertSame(User::ROLE_SUPER_ADMIN, User::find($administrator)->role);
        $this->assertNull(User::find($administrator)->college_id);
        $this->assertSame('faculty', User::find($faculty)->role);
        $this->assertSame('student', User::find($student)->role);
        $this->assertTrue(Schema::hasColumn('users', 'college_id'));
    }

    public function test_rolling_back_turns_both_administrator_roles_into_the_single_role(): void
    {
        $superAdmin = User::factory()->admin()->create();
        $collegeAdmin = User::factory()->collegeAdmin()->create();

        $this->migration()->down();

        $this->assertSame(['admin', 'admin'], DB::table('users')->whereIn('id', [$superAdmin->id, $collegeAdmin->id])->pluck('role')->all());

        $this->migration()->up();
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_08_234449_split_administrator_role.php');
    }

    private function insertAccount(string $id, string $role): int
    {
        return DB::table('users')->insertGetId([
            'first_name' => 'Test',
            'last_name' => 'Account',
            'employee_student_id' => $id,
            'email' => strtolower($id).'@roomlink.test',
            'password' => bcrypt('password'),
            'role' => $role,
            'is_active' => true,
        ]);
    }
}
