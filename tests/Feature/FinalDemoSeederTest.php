<?php

namespace Tests\Feature;

use App\Models\ClassSession;
use App\Models\College;
use App\Models\Faculty;
use App\Models\Program;
use App\Models\Room;
use App\Models\Section;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\FinalDemoSeeder;
use Database\Seeders\ProgramSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FinalDemoSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $student;

    private ClassSession $existingClass;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-15 09:00:00');

        $this->seed([ProgramSeeder::class, DepartmentSeeder::class]);
        $rooms = Room::factory()->count(10)->create();

        $bsit = Program::where('program_code', 'BSIT')->sole();
        $section = Section::factory()->create(['section_name' => 'AI31', 'program_id' => $bsit->id]);
        $this->student = User::factory()->create(['role' => 'student', 'employee_student_id' => '2409001', 'program_id' => $bsit->id]);
        $this->existingClass = ClassSession::factory()->create(['section_id' => $section->id, 'room_id' => $rooms[0]->id, 'start_time' => '07:30', 'end_time' => '12:00']);

        $this->seed(FinalDemoSeeder::class);
    }

    public function test_each_college_has_five_faculty_members_with_a_full_load(): void
    {
        foreach (College::all() as $college) {
            $members = Faculty::forCollege($college->id)->where('employee_id', 'like', 'DEMO-%')->get();

            $this->assertCount(5, $members, $college->college_code);

            foreach ($members as $member) {
                $this->assertSame(10, $member->classSessions()->count(), $member->employee_id);
                $this->assertTrue(Hash::check($member->last_name, $member->user->password));
            }
        }
    }

    public function test_no_room_faculty_member_or_section_is_double_booked(): void
    {
        $classes = ClassSession::all();

        foreach ($classes as $class) {
            $overlapping = $classes->filter(fn (ClassSession $other) => $other->isNot($class)
                && $other->day === $class->day
                && $other->start_time < $class->end_time
                && $other->end_time > $class->start_time);

            foreach (['room_id', 'faculty_id', 'section_id'] as $column) {
                $this->assertFalse($overlapping->contains($column, $class->{$column}), "Class {$class->id} shares its {$column}.");
            }
        }

        $this->assertModelExists($this->existingClass);
    }

    public function test_students_join_the_section_of_their_year(): void
    {
        $this->assertSame(['AI31'], $this->student->sections->pluck('section_name')->all());
    }

    public function test_running_it_again_changes_nothing(): void
    {
        $before = [ClassSession::count(), Faculty::count(), User::count(), Section::count()];

        $this->seed(FinalDemoSeeder::class);

        $this->assertSame($before, [ClassSession::count(), Faculty::count(), User::count(), Section::count()]);
        $this->assertSame(1, $this->student->sections()->count());
    }
}
