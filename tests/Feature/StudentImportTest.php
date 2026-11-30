<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StudentImportTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    private function upload(string $contents): TestResponse
    {
        return $this->actingAs($this->admin)
            ->from(route('users.index', ['role' => 'student']))
            ->post(route('users.import.preview'), [
                'document' => UploadedFile::fake()->createWithContent('class-list.csv', $contents),
                'department' => 'BSIT',
            ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function createAccounts(array $rows, string $password = 'welcome-2026'): TestResponse
    {
        return $this->actingAs($this->admin)->post(route('users.import.store'), [
            'department' => 'BSIT',
            'password' => $password,
            'password_confirmation' => $password,
            'rows' => $rows,
        ]);
    }

    public function test_the_students_page_offers_an_import(): void
    {
        $this->actingAs($this->admin)
            ->get(route('users.index', ['role' => 'student']))
            ->assertSee('Import Students')
            ->assertSee('data-dialog="students"', false);

        $this->actingAs($this->admin)
            ->get(route('users.index', ['role' => 'admin']))
            ->assertDontSee('Import Students');
    }

    public function test_the_list_is_shown_for_review_with_each_students_email(): void
    {
        User::factory()->student()->create(['employee_student_id' => '2401362']);

        $this->upload("No.,Student ID,Name\n1,2401361,\"DIOCTON, ALEXANDER M.\"\n2,2401362,\"Santos, Maria\"")
            ->assertOk()
            ->assertViewIs('admin.users.import-preview')
            ->assertSeeInOrder(['2401361', 'Diocton', 'Alexander', 'M.', '2401361@lnu.edu.ph', 'New'])
            ->assertSeeInOrder(['2401362', 'Has an account'])
            ->assertViewHas('rows', fn ($rows) => $rows->pluck('import')->all() === [true, false]);

        $this->assertSame(2, User::count());
    }

    public function test_a_file_without_students_is_refused(): void
    {
        $this->upload("Subject,Units\nIT 110,3")
            ->assertRedirect(route('users.index', ['role' => 'student']))
            ->assertSessionHasErrors('document');
    }

    public function test_the_selected_students_get_accounts_that_sign_in_with_their_student_id(): void
    {
        $this->createAccounts([
            ['import' => '1', 'student_id' => '2401361', 'last_name' => 'Diocton', 'first_name' => 'Alexander', 'middle_name' => 'M.'],
            ['student_id' => '2401362', 'last_name' => 'Santos', 'first_name' => 'Maria', 'middle_name' => ''],
        ])
            ->assertRedirect(route('users.index', ['role' => 'student']))
            ->assertSessionHas('success', 'Created 1 student account.');

        $student = User::where('employee_student_id', '2401361')->sole();
        $this->assertSame(['2401361@lnu.edu.ph', 'student', 'BSIT', 'Diocton'], [$student->email, $student->role, $student->department, $student->last_name]);
        $this->assertTrue(Hash::check('welcome-2026', $student->password));
        $this->assertDatabaseMissing('users', ['employee_student_id' => '2401362']);
    }

    public function test_students_who_already_have_an_account_are_left_as_they_are(): void
    {
        $existing = User::factory()->student()->create(['employee_student_id' => '2401361', 'first_name' => 'Alex']);

        $this->createAccounts([
            ['import' => '1', 'student_id' => '2401361', 'last_name' => 'Diocton', 'first_name' => 'Alexander'],
            ['import' => '1', 'student_id' => '2401363', 'last_name' => 'Reyes', 'first_name' => 'Ana'],
        ])->assertSessionHas('success', 'Created 1 student account; 1 already had an account.');

        $this->assertSame('Alex', $existing->fresh()->first_name);
    }

    public function test_a_password_is_needed_and_the_review_keeps_the_edits(): void
    {
        $this->createAccounts([
            ['import' => '1', 'student_id' => '2401361', 'last_name' => 'Diocton', 'first_name' => 'Alexandre'],
        ], password: '')
            ->assertOk()
            ->assertViewIs('admin.users.import-preview')
            ->assertSee('Set the password the students will first sign in with.')
            ->assertSee('value="Alexandre"', false);

        $this->assertSame(1, User::count());
    }

    public function test_only_administrators_can_import(): void
    {
        $this->actingAs(User::factory()->faculty()->create())
            ->post(route('users.import.store'))
            ->assertForbidden();
    }
}
