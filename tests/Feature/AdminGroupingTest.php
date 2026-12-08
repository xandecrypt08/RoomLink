<?php

namespace Tests\Feature;

use App\Models\ClassSession;
use App\Models\College;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Program;
use App\Models\Section;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AdminGroupingTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $admin;

    private College $cas;

    private Program $bsit;

    private Program $bsbio;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->cas = College::factory()->create(['college_code' => 'CAS', 'college_name' => 'College of Arts and Sciences']);
        $this->bsit = Program::factory()->create(['college_id' => $this->cas->id, 'program_code' => 'BSIT', 'program_name' => 'Information Technology']);
        $this->bsbio = Program::factory()->create(['college_id' => $this->cas->id, 'program_code' => 'BSBio', 'program_name' => 'Biology']);
    }

    private function subjectIn(Program ...$programs): Subject
    {
        $subject = Subject::factory()->create();
        $subject->programs()->attach(collect($programs)->pluck('id'));

        return $subject;
    }

    public function test_a_section_takes_the_program_of_its_subjects(): void
    {
        $section = Section::factory()->create();
        $shared = $this->subjectIn($this->bsit, $this->bsbio);

        ClassSession::factory()->create(['section_id' => $section->id, 'subject_id' => $shared->id]);
        $this->assertNull($section->fresh()->program_id, 'A subject of two programs alone decides nothing.');

        ClassSession::factory()->create(['section_id' => $section->id, 'subject_id' => $this->subjectIn($this->bsit)->id, 'day' => 'T']);
        $this->assertSame($this->bsit->id, $section->fresh()->program_id);

        // Once known, it stays.
        ClassSession::factory()->create(['section_id' => $section->id, 'subject_id' => $this->subjectIn($this->bsbio)->id, 'day' => 'W']);
        ClassSession::factory()->create(['section_id' => $section->id, 'subject_id' => $this->subjectIn($this->bsbio)->id, 'day' => 'F']);
        $this->assertSame($this->bsit->id, $section->fresh()->program_id);
    }

    public function test_class_sessions_list_sections_by_college_and_program(): void
    {
        Section::factory()->create(['section_name' => 'AI31', 'program_id' => $this->bsit->id]);
        Section::factory()->create(['section_name' => 'BIO21', 'program_id' => $this->bsbio->id]);
        Section::factory()->create(['section_name' => 'ZZ99']);

        $this->actingAs($this->admin)
            ->get(route('schedules.index'))
            ->assertSeeInOrder(['College of Arts and Sciences', 'BSBio', 'BIO21', 'BSIT', 'AI31', 'Program not set', 'ZZ99']);

        $this->actingAs($this->admin)
            ->post(route('sections.store'), ['section_name' => 'AI32', 'program_id' => $this->bsit->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($this->bsit->id, Section::where('section_name', 'AI32')->value('program_id'));
    }

    public function test_timetable_choices_are_grouped(): void
    {
        Section::factory()->create(['section_name' => 'AI31', 'program_id' => $this->bsit->id]);
        $unit = Department::factory()->for($this->cas)->create(['department_name' => 'BSIT Unit Faculty']);
        Faculty::factory()->create(['last_name' => 'Cruz', 'department_id' => $unit->id]);

        $this->actingAs($this->admin)
            ->get(route('timetable', ['type' => 'section']))
            ->assertSeeInOrder(['<optgroup label="BSIT · Information Technology">', 'AI31'], false);

        $this->actingAs($this->admin)
            ->get(route('timetable', ['type' => 'faculty']))
            ->assertSeeInOrder(['<optgroup label="CAS · BSIT Unit Faculty">', 'Cruz'], false);
    }

    public function test_user_accounts_list_faculty_by_unit_and_students_by_program(): void
    {
        $unit = Department::factory()->for($this->cas)->create(['department_name' => 'BSIT Unit Faculty']);
        $teacher = User::factory()->faculty()->create(['last_name' => 'Cruz']);
        Faculty::factory()->for($teacher)->create(['employee_id' => $teacher->employee_student_id, 'last_name' => 'Cruz', 'department_id' => $unit->id, 'email' => $teacher->email]);
        User::factory()->faculty()->create(['last_name' => 'Abad']);

        $this->actingAs($this->admin)
            ->get(route('users.index', ['role' => 'faculty']))
            ->assertSeeInOrder(['CAS · BSIT Unit Faculty', 'Cruz', 'No faculty record', 'Abad']);

        User::factory()->student()->create(['last_name' => 'Reyes', 'program_id' => $this->bsit->id]);
        User::factory()->student()->create(['last_name' => 'Santos', 'program_id' => $this->bsbio->id]);
        User::factory()->student()->create(['last_name' => 'Uy']);

        $this->actingAs($this->admin)
            ->get(route('users.index', ['role' => 'student']))
            ->assertSeeInOrder(['BSBio · Biology', 'Santos', 'BSIT · Information Technology', 'Reyes', 'Program not set', 'Uy']);
    }

    public function test_a_students_program_names_their_department(): void
    {
        $this->actingAs($this->admin)->post(route('users.store'), [
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
            'employee_student_id' => '2401399',
            'role' => 'student',
            'program_id' => $this->bsit->id,
            'department' => 'typed',
        ])->assertSessionHasNoErrors();

        $student = User::where('employee_student_id', '2401399')->sole();
        $this->assertSame([$this->bsit->id, 'BSIT'], [$student->program_id, $student->department]);

        $this->actingAs($this->admin)->put(route('users.update', $student), [
            ...$student->only(['first_name', 'last_name', 'employee_student_id', 'email']),
            'role' => User::ROLE_SUPER_ADMIN,
            'program_id' => $this->bsit->id,
        ])->assertSessionHasNoErrors();

        $this->assertNull($student->fresh()->program_id);
    }

    public function test_curriculum_subjects_fold_by_year_and_semester(): void
    {
        $subject = Subject::factory()->create(['subject_code' => 'IT-101']);
        $subject->programs()->attach($this->bsit, ['year_level' => 1, 'semester' => 1]);

        $this->actingAs($this->admin)
            ->get(route('curriculum.index'))
            ->assertSee('data-fold-all="open"', false)
            ->assertSee('data-fold-all="close"', false)
            ->assertSeeInOrder(['data-term-toggle', 'First Year · First Semester', '1 subject', 'class="is-folded" data-term-row', 'IT-101'], false);
    }

    public function test_equipment_has_a_short_description(): void
    {
        $this->actingAs($this->admin)
            ->get(route('classrooms.index'))
            ->assertSee('What a room can have.')
            ->assertDontSee('such as a projector');
    }
}
