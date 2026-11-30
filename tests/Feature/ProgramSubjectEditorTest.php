<?php

namespace Tests\Feature;

use App\Models\ClassSession;
use App\Models\Program;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ProgramSubjectEditorTest extends TestCase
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

    private function subject(string $code, string $title, ?int $year = 1, ?int $semester = 1): Subject
    {
        $subject = Subject::factory()->create(['subject_code' => $code, 'subject_name' => $title]);
        $subject->programs()->attach($this->bsit, ['year_level' => $year, 'semester' => $semester]);

        return $subject;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function save(array $rows): TestResponse
    {
        return $this->actingAs($this->admin)
            ->from(route('programs.subjects.edit', $this->bsit))
            ->put(route('programs.subjects.update', $this->bsit), ['rows' => $rows]);
    }

    /**
     * @return array<string, array{0: int|null, 1: int|null}>
     */
    private function terms(): array
    {
        return $this->bsit->subjects()->get()->mapWithKeys(fn (Subject $subject) => [$subject->subject_code => [$subject->pivot->year_level, $subject->pivot->semester]])->all();
    }

    public function test_the_curriculum_links_to_each_programs_editor(): void
    {
        $this->actingAs($this->admin)
            ->get(route('curriculum.index'))
            ->assertSee(route('programs.subjects.edit', $this->bsit), false);
    }

    public function test_the_editor_groups_the_programs_subjects_like_its_prospectus(): void
    {
        $this->subject('IT-104', 'Discrete Mathematics', 1, 2);
        $this->subject('IT-101', 'IT Fundamentals', 1, 1);
        $shared = $this->subject('GE-101', 'Understanding the Self', 1, 1);
        $shared->programs()->attach(Program::factory()->create(['program_code' => 'BSED']));

        $this->actingAs($this->admin)
            ->get(route('programs.subjects.edit', $this->bsit))
            ->assertOk()
            ->assertSeeInOrder([
                '<option value="1" selected>First Semester</option>', 'GE-101', 'Also in BSED', 'IT-101',
                '<option value="2" selected>Second Semester</option>', 'IT-104',
            ], false)
            ->assertSee('data-new-row', false)
            ->assertSee('+ Year &amp; semester', false);
    }

    public function test_codes_titles_years_new_and_removed_subjects_are_saved_together(): void
    {
        $kept = $this->subject('IT-101', 'IT Fundamentals');
        $removed = $this->subject('IT-999', 'Not a subject');
        $withClasses = $this->subject('IT-102', 'Accounting');
        ClassSession::factory()->create(['subject_id' => $withClasses->id]);
        $elsewhere = Subject::factory()->create(['subject_code' => 'GE-101', 'subject_name' => 'Understanding the Self']);

        $this->save([
            ['id' => $kept->id, 'keep' => '1', 'code' => 'it 101', 'title' => 'Information Technology Fundamentals', 'year_level' => '1', 'semester' => '2'],
            ['id' => $removed->id, 'code' => 'IT-999', 'title' => 'Not a subject', 'year_level' => '1', 'semester' => '1'],
            ['id' => $withClasses->id, 'code' => 'IT-102', 'title' => 'Accounting', 'year_level' => '1', 'semester' => '1'],
            ['keep' => '1', 'code' => 'IT-130', 'title' => 'Hardware Repair', 'year_level' => '1', 'semester' => '2'],
            ['keep' => '1', 'code' => 'GE-101', 'title' => 'ignored', 'year_level' => '1', 'semester' => '1'],
        ])
            ->assertRedirect(route('curriculum.index', ['program' => $this->bsit->id]))
            ->assertSessionHas('success', 'BSIT subjects saved: 1 kept, 2 added, 2 removed.');

        $this->assertSame(['IT-101', 'Information Technology Fundamentals'], [$kept->fresh()->subject_code, $kept->fresh()->subject_name]);
        $this->assertEqualsCanonicalizing(['IT-101' => [1, 2], 'IT-130' => [1, 2], 'GE-101' => [1, 1]], $this->terms());
        $this->assertModelMissing($removed);
        $this->assertModelExists($withClasses);
        $this->assertSame('Understanding the Self', $elsewhere->fresh()->subject_name);
    }

    public function test_a_code_used_by_another_subject_or_listed_twice_is_refused(): void
    {
        $subject = $this->subject('IT-101', 'IT Fundamentals');
        Subject::factory()->create(['subject_code' => 'IT-200', 'subject_name' => 'Elsewhere']);

        $this->save([['id' => $subject->id, 'keep' => '1', 'code' => 'IT-200', 'title' => 'IT Fundamentals']])
            ->assertRedirect(route('programs.subjects.edit', $this->bsit))
            ->assertSessionHasErrors(['rows.0.code' => 'IT-200 is already used by another subject, Elsewhere.']);

        $this->save([
            ['id' => $subject->id, 'keep' => '1', 'code' => 'IT-101', 'title' => 'IT Fundamentals'],
            ['keep' => '1', 'code' => 'IT 101', 'title' => 'Again'],
        ])->assertSessionHasErrors(['rows.1.code' => 'IT-101 is listed twice.']);

        $this->assertSame('IT-101', $subject->fresh()->subject_code);
    }

    public function test_after_a_failed_save_the_page_shows_what_was_typed(): void
    {
        $subject = $this->subject('IT-101', 'IT Fundamentals');

        $this->save([
            ['id' => $subject->id, 'keep' => '1', 'code' => 'IT-101', 'title' => 'Renamed Fundamentals', 'year_level' => '2', 'semester' => '1'],
            ['keep' => '1', 'code' => '', 'title' => 'No code yet', 'year_level' => '2', 'semester' => '1'],
        ]);

        $this->actingAs($this->admin)
            ->get(route('programs.subjects.edit', $this->bsit))
            ->assertSee('Every subject needs a Course No.')
            ->assertSee('value="Renamed Fundamentals"', false)
            ->assertSee('value="No code yet"', false);
    }

    public function test_only_administrators_can_edit(): void
    {
        $this->actingAs(User::factory()->faculty()->create())
            ->get(route('programs.subjects.edit', $this->bsit))
            ->assertForbidden();
    }
}
