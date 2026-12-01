<?php

namespace Tests\Feature;

use App\Models\Program;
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

    private Program $bsit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->bsit = Program::factory()->create(['program_code' => 'BSIT']);
    }

    private function upload(string $contents): TestResponse
    {
        return $this->actingAs($this->admin)
            ->from(route('users.index', ['role' => 'student']))
            ->post(route('users.import.preview'), [
                'document' => UploadedFile::fake()->createWithContent('class-list.csv', $contents),
                'program_id' => $this->bsit->id,
            ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function createAccounts(array $rows): TestResponse
    {
        return $this->actingAs($this->admin)->post(route('users.import.store'), [
            'program_id' => $this->bsit->id,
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
        $this->assertSame(['2401361@lnu.edu.ph', 'student', 'BSIT', $this->bsit->id, 'Diocton'], [$student->email, $student->role, $student->department, $student->program_id, $student->last_name]);
        $this->assertTrue(Hash::check('Diocton', $student->password));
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

    public function test_a_missing_name_is_refused_and_the_review_keeps_the_edits(): void
    {
        $this->createAccounts([
            ['import' => '1', 'student_id' => '2401361', 'last_name' => '', 'first_name' => 'Alexandre'],
        ])
            ->assertOk()
            ->assertViewIs('admin.users.import-preview')
            ->assertSee('Every selected row needs a last name.')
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
