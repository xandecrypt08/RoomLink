<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\Program;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Administrators put students in their sections, on the account form or with
 * a class list. A College Administrator only uses their college's sections.
 */
class StudentSectionsTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $admin;

    private User $casAdmin;

    private Program $casProgram;

    private Section $ai31;

    private Section $ai32;

    private Section $coeSection;

    protected function setUp(): void
    {
        parent::setUp();

        $cas = College::factory()->create();
        $this->casProgram = Program::factory()->create(['college_id' => $cas->id]);
        $this->ai31 = Section::factory()->create(['section_name' => 'AI31', 'program_id' => $this->casProgram->id]);
        $this->ai32 = Section::factory()->create(['section_name' => 'AI32', 'program_id' => $this->casProgram->id]);
        $this->coeSection = Section::factory()->create(['section_name' => 'ED11', 'program_id' => Program::factory()->create(['college_id' => College::factory()->create()->id])->id]);

        $this->admin = User::factory()->admin()->create();
        $this->casAdmin = User::factory()->collegeAdmin($cas)->create();
    }

    public function test_a_student_is_put_in_several_sections_on_the_account_form(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.store'), $this->student(['sections' => [$this->ai31->id, $this->ai32->id]]))
            ->assertSessionHasNoErrors();

        $student = User::where('employee_student_id', '2409001')->sole();
        $this->assertEqualsCanonicalizing([$this->ai31->id, $this->ai32->id], $student->sections->pluck('id')->all());

        $this->actingAs($this->admin)
            ->get(route('users.index', ['role' => 'student']))
            ->assertSee('Sections: AI31, AI32');

        $form = $this->actingAs($this->admin)->get(route('users.edit', $student))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="sections\[\]" value="'.$this->ai31->id.'"\s+checked/', $form);
        $this->assertDoesNotMatchRegularExpression('/name="sections\[\]" value="'.$this->coeSection->id.'"\s+checked/', $form);

        // Editing replaces the sections; another role is in none.
        $this->actingAs($this->admin)
            ->put(route('users.update', $student), $this->student(['sections' => [$this->ai32->id]]))
            ->assertSessionHasNoErrors();
        $this->assertSame([$this->ai32->id], $student->sections()->pluck('sections.id')->all());

        $this->actingAs($this->admin)
            ->put(route('users.update', $student), $this->student(['role' => 'faculty', 'sections' => [$this->ai31->id]]))
            ->assertSessionHasNoErrors();
        $this->assertSame(0, $student->sections()->count());
    }

    public function test_a_college_administrator_only_uses_their_colleges_sections(): void
    {
        $this->actingAs($this->casAdmin)
            ->post(route('users.store'), $this->student(['sections' => [$this->coeSection->id]]))
            ->assertSessionHasErrors('sections.0');

        $this->actingAs($this->casAdmin)
            ->post(route('users.store'), $this->student(['sections' => [$this->ai31->id]]))
            ->assertSessionHasNoErrors();

        // Another college put the student in its section too; it stays when this college edits.
        $student = User::where('employee_student_id', '2409001')->sole();
        $student->sections()->attach($this->coeSection);

        $this->actingAs($this->casAdmin)
            ->put(route('users.update', $student), $this->student(['sections' => [$this->ai32->id]]))
            ->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([$this->ai32->id, $this->coeSection->id], $student->sections()->pluck('sections.id')->all());
    }

    public function test_a_class_list_puts_students_in_their_sections_and_reports_rows_that_do_not_match(): void
    {
        $first = User::factory()->student()->create(['employee_student_id' => '2401001']);
        $second = User::factory()->student()->create(['employee_student_id' => '2401002']);
        $first->sections()->attach($this->ai31);

        $csv = "Student ID,Section\n2401001,AI31\n2401001,ai32\n2401002,AI31\n2409999,AI31\n2401002,XX99\n";

        $this->actingAs($this->admin)
            ->post(route('sections.students.import'), ['class_list' => UploadedFile::fake()->createWithContent('class-list.csv', $csv)])
            ->assertRedirect(route('schedules.index'))
            ->assertSessionHas('success', '2 students added to their sections.')
            ->assertSessionHas('notMatched', [
                'Row 5: no student account has the ID number "2409999".',
                'Row 6: no section named "XX99".',
            ]);

        $this->assertEqualsCanonicalizing([$this->ai31->id, $this->ai32->id], $first->sections()->pluck('sections.id')->all());
        $this->assertSame([$this->ai31->id], $second->sections()->pluck('sections.id')->all());
    }

    public function test_a_college_administrators_class_list_only_fills_their_colleges_sections(): void
    {
        $student = User::factory()->student()->create(['employee_student_id' => '2401001']);

        $this->actingAs($this->casAdmin)
            ->post(route('sections.students.import'), ['class_list' => UploadedFile::fake()->createWithContent('list.csv', "2401001,ED11\n2401001,AI31\n")])
            ->assertSessionHas('notMatched', ['Row 1: no section named "ED11" in your college.']);

        $this->assertSame([$this->ai31->id], $student->sections()->pluck('sections.id')->all());
    }

    public function test_the_class_list_must_be_a_csv_file(): void
    {
        $this->actingAs($this->admin)
            ->post(route('sections.students.import'), ['class_list' => UploadedFile::fake()->create('list.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors(['class_list' => 'Upload a CSV file: the student ID number and the section on each row.']);
    }

    /**
     * A student account's form details.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function student(array $overrides = []): array
    {
        return [
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
            'employee_student_id' => '2409001',
            'email' => 'ana.reyes@lnu.edu.ph',
            'role' => 'student',
            'program_id' => $this->casProgram->id,
            ...$overrides,
        ];
    }
}
