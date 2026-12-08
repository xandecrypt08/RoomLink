<?php

namespace Tests\Feature;

use App\Actions\EndRoomSession;
use App\Actions\StartRoomSession;
use App\Models\ClassSession;
use App\Models\Faculty;
use App\Models\Room;
use App\Models\RoomSession;
use App\Models\Section;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class FacultyLocatorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // Monday 2026-10-12, 09:00
        $this->travelTo(Carbon::parse('2026-10-12 09:00:00'));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('faculty-locator.index'))
            ->assertRedirect(route('login'));
    }

    #[TestWith(['admin'])]
    #[TestWith(['faculty'])]
    #[TestWith(['student'])]
    public function test_every_signed_in_role_can_open_the_locator(string $role): void
    {
        $this->actingAs(User::factory()->{$role}()->create())
            ->get(route('faculty-locator.index'))
            ->assertOk();
    }

    public function test_shows_where_a_faculty_member_is_teaching_with_subject_section_and_schedule(): void
    {
        $faculty = Faculty::factory()->create(['first_name' => 'Maria', 'last_name' => 'Santos']);
        $this->startScheduledClass($faculty, Room::factory()->create(['room_name' => 'Room 301']), [
            'subject_id' => Subject::factory()->create(['subject_code' => 'IT 213', 'subject_name' => 'Data Structures']),
            'section_id' => Section::factory()->create(['section_name' => 'BSIT 2-A']),
        ]);

        $this->actingAs(User::factory()->faculty()->create())
            ->get(route('faculty-locator.index'))
            ->assertOk()
            ->assertSeeInOrder(['Maria Santos', 'IT 213', 'Data Structures', 'BSIT 2-A', 'Room 301', '8:00 AM', '10:00 AM']);
    }

    public function test_faculty_member_disappears_from_the_locator_once_their_session_ends(): void
    {
        $faculty = Faculty::factory()->create(['last_name' => 'Santos']);
        $session = $this->startScheduledClass($faculty, Room::factory()->create());
        $viewer = User::factory()->faculty()->create();

        $this->actingAs($viewer)
            ->get(route('faculty-locator.index'))
            ->assertSee('Santos');

        app(EndRoomSession::class)->handle($session);

        $this->actingAs($viewer)
            ->get(route('faculty-locator.index'))
            ->assertDontSee('Santos')
            ->assertSee('No faculty members are holding a class right now.');
    }

    public function test_session_left_running_after_its_scheduled_class_ends_is_hidden(): void
    {
        $faculty = Faculty::factory()->create(['last_name' => 'Santos']);
        $this->startScheduledClass($faculty, Room::factory()->create());

        $this->travelTo(Carbon::parse('2026-10-12 10:00:00'));

        $this->actingAs(User::factory()->faculty()->create())
            ->get(route('faculty-locator.index'))
            ->assertViewHas('locatedSessions', fn ($sessions) => $sessions->isEmpty())
            ->assertDontSee('Santos');
    }

    public function test_temporary_session_left_running_from_a_previous_day_is_hidden(): void
    {
        RoomSession::factory()->create(['started_at' => Carbon::parse('2026-10-11 15:00:00')]);

        $this->actingAs(User::factory()->faculty()->create())
            ->get(route('faculty-locator.index'))
            ->assertViewHas('locatedSessions', fn ($sessions) => $sessions->isEmpty());
    }

    public function test_temporary_session_is_listed_with_the_time_it_started(): void
    {
        $faculty = Faculty::factory()->create(['last_name' => 'Santos']);
        $this->travelTo(Carbon::parse('2026-10-12 08:45:00'));
        app(StartRoomSession::class)->handle(Room::factory()->create(['room_name' => 'Room 105']), $faculty);
        $this->travelTo(Carbon::parse('2026-10-12 09:00:00'));

        $this->actingAs(User::factory()->faculty()->create())
            ->get(route('faculty-locator.index'))
            ->assertSeeInOrder(['Santos', 'Temporary Session', 'Room 105', 'Since 8:45 AM']);
    }

    public function test_faculty_members_are_listed_by_last_name(): void
    {
        $this->startScheduledClass(Faculty::factory()->create(['last_name' => 'Villanueva']), Room::factory()->create());
        $this->startScheduledClass(Faculty::factory()->create(['last_name' => 'Aquino']), Room::factory()->create());

        $this->actingAs(User::factory()->faculty()->create())
            ->get(route('faculty-locator.index'))
            ->assertSeeInOrder(['Aquino', 'Villanueva']);
    }

    public function test_faculty_names_are_escaped(): void
    {
        $faculty = Faculty::factory()->create(['last_name' => '<script>alert(1)</script>']);
        $this->startScheduledClass($faculty, Room::factory()->create());

        $this->actingAs(User::factory()->faculty()->create())
            ->get(route('faculty-locator.index'))
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    public function test_a_student_sees_only_the_faculty_teaching_their_sections(): void
    {
        $ownSection = Section::factory()->create(['section_name' => 'AI31']);
        $this->startScheduledClass(Faculty::factory()->create(['last_name' => 'Santos']), Room::factory()->create(), ['section_id' => $ownSection->id]);
        $this->startScheduledClass(Faculty::factory()->create(['last_name' => 'Villanueva']), Room::factory()->create());

        $this->actingAs($this->studentIn($ownSection))
            ->get(route('faculty-locator.index'))
            ->assertOk()
            ->assertSee('Santos')
            ->assertDontSee('Villanueva')
            ->assertSee('Your teachers who are holding one of your classes right now.');
    }

    public function test_a_student_in_two_sections_sees_the_teachers_of_both(): void
    {
        $regular = Section::factory()->create();
        $irregular = Section::factory()->create();
        $this->startScheduledClass(Faculty::factory()->create(['last_name' => 'Santos']), Room::factory()->create(), ['section_id' => $regular->id]);
        $this->startScheduledClass(Faculty::factory()->create(['last_name' => 'Aquino']), Room::factory()->create(), ['section_id' => $irregular->id]);
        $this->startScheduledClass(Faculty::factory()->create(['last_name' => 'Villanueva']), Room::factory()->create());

        $this->actingAs($this->studentIn($regular, $irregular))
            ->get(route('faculty-locator.index'))
            ->assertSeeInOrder(['Aquino', 'Santos'])
            ->assertDontSee('Villanueva');
    }

    public function test_a_student_in_no_section_is_told_why_the_list_is_empty(): void
    {
        $this->startScheduledClass(Faculty::factory()->create(['last_name' => 'Santos']), Room::factory()->create());

        $this->actingAs(User::factory()->student()->create())
            ->get(route('faculty-locator.index'))
            ->assertOk()
            ->assertSee("You're not in a section yet", false)
            ->assertDontSee('Santos');
    }

    public function test_a_student_does_not_see_temporary_sessions(): void
    {
        app(StartRoomSession::class)->handle(Room::factory()->create(), Faculty::factory()->create(['last_name' => 'Santos']));

        $this->actingAs($this->studentIn(Section::factory()->create()))
            ->get(route('faculty-locator.index'))
            ->assertDontSee('Santos')
            ->assertSee('None of your teachers are holding one of your classes right now.');
    }

    public function test_a_students_teacher_disappears_once_the_session_ends(): void
    {
        $section = Section::factory()->create();
        $session = $this->startScheduledClass(Faculty::factory()->create(['last_name' => 'Santos']), Room::factory()->create(), ['section_id' => $section->id]);
        $student = $this->studentIn($section);

        $this->actingAs($student)->get(route('faculty-locator.index'))->assertSee('Santos');

        app(EndRoomSession::class)->handle($session);

        $this->actingAs($student)->get(route('faculty-locator.index'))->assertDontSee('Santos');
    }

    #[TestWith(['admin'])]
    #[TestWith(['collegeAdmin'])]
    #[TestWith(['faculty'])]
    public function test_faculty_and_administrators_still_see_everyone(string $role): void
    {
        $this->startScheduledClass(Faculty::factory()->create(['last_name' => 'Santos']), Room::factory()->create());
        $this->startScheduledClass(Faculty::factory()->create(['last_name' => 'Villanueva']), Room::factory()->create());

        $this->actingAs(User::factory()->{$role}()->create())
            ->get(route('faculty-locator.index'))
            ->assertSee('Santos')
            ->assertSee('Villanueva');
    }

    /**
     * A student in the given sections.
     */
    private function studentIn(Section ...$sections): User
    {
        $student = User::factory()->student()->create();
        $student->sections()->attach(collect($sections)->pluck('id'));

        return $student;
    }

    /**
     * Start the faculty member's Monday 08:00-10:00 class in the given room.
     *
     * @param  array<string, mixed>  $scheduleAttributes
     */
    public function test_students_see_a_faculty_members_contact_number(): void
    {
        $faculty = Faculty::factory()->create(['first_name' => 'Maria', 'last_name' => 'Santos', 'contact_number' => '0917 123 4567']);
        $section = Section::factory()->create();
        $this->startScheduledClass($faculty, Room::factory()->create(), ['section_id' => $section->id]);

        $this->actingAs($this->studentIn($section))
            ->get(route('faculty-locator.index'))
            ->assertSeeInOrder(['Maria Santos', '0917 123 4567'])
            ->assertSee('href="tel:09171234567"', false);
    }

    private function startScheduledClass(Faculty $faculty, Room $room, array $scheduleAttributes = []): RoomSession
    {
        $schedule = ClassSession::factory()->for($faculty)->create(['room_id' => $room->id, ...$scheduleAttributes]);

        return app(StartRoomSession::class)->handle($room, $faculty, $schedule);
    }
}
