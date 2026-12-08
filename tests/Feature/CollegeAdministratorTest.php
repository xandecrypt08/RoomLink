<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureAdminUsesComputer;
use App\Models\AcademicTerm;
use App\Models\Building;
use App\Models\Campus;
use App\Models\ClassSession;
use App\Models\College;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Floor;
use App\Models\Program;
use App\Models\Room;
use App\Models\RoomIssue;
use App\Models\Section;
use App\Models\Subject;
use App\Models\User;
use App\Notifications\RoomIssueReported;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The Super Administrator manages everything; a College Administrator only
 * their own college's records, and never campuses, rooms or administrators.
 */
class CollegeAdministratorTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';

    private College $cas;

    private College $coe;

    private User $superAdmin;

    private User $casAdmin;

    /**
     * One college's records, keyed by kind.
     *
     * @var array<string, array{unit: Department, program: Program, section: Section, faculty: Faculty, subject: Subject, room: Room, class: ClassSession}>
     */
    private array $records = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->cas = College::factory()->create(['college_code' => 'CAS', 'college_name' => 'College of Arts and Sciences']);
        $this->coe = College::factory()->create(['college_code' => 'COE', 'college_name' => 'College of Education']);

        foreach (['cas' => $this->cas, 'coe' => $this->coe] as $key => $college) {
            $unit = Department::factory()->create(['college_id' => $college->id]);
            $program = Program::factory()->create(['college_id' => $college->id]);
            $section = Section::factory()->create(['program_id' => $program->id]);
            $faculty = Faculty::factory()->create(['department_id' => $unit->id]);
            $subject = Subject::factory()->create();
            $subject->programs()->attach($program);
            $room = Room::factory()->create();

            $this->records[$key] = [
                'unit' => $unit,
                'program' => $program,
                'section' => $section,
                'faculty' => $faculty,
                'subject' => $subject,
                'room' => $room,
                'class' => ClassSession::factory()->create([
                    'faculty_id' => $faculty->id,
                    'section_id' => $section->id,
                    'subject_id' => $subject->id,
                    'room_id' => $room->id,
                ]),
            ];
        }

        $this->superAdmin = User::factory()->admin()->create();
        $this->casAdmin = User::factory()->collegeAdmin($this->cas)->create();
    }

    // ------------------------------------------------------------ Super Administrator

    public function test_the_super_administrator_sees_every_college(): void
    {
        $this->actingAs($this->superAdmin);

        $this->get(route('schedules.index'))
            ->assertOk()
            ->assertViewHas('schedules', fn ($schedules) => $schedules->pluck('id')->sort()->values()->all() === [$this->records['cas']['class']->id, $this->records['coe']['class']->id]);

        $this->get(route('curriculum.index', ['college' => $this->coe->id]))
            ->assertOk()
            ->assertSee($this->records['coe']['program']->program_name);

        $this->get(route('faculties.show', $this->records['coe']['faculty']))->assertOk();
        $this->get(route('classrooms.index'))->assertOk()->assertSee('+ Campus');
    }

    public function test_the_super_administrator_creates_a_college_administrator_for_a_college(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('users.store'), $this->account(['role' => User::ROLE_COLLEGE_ADMIN, 'college_id' => $this->coe->id]))
            ->assertRedirect(route('users.index', ['role' => 'admin']));

        $account = User::where('employee_student_id', 'NEW-001')->sole();
        $this->assertSame([User::ROLE_COLLEGE_ADMIN, $this->coe->id], [$account->role, $account->college_id]);

        // The list shows the college they manage.
        $this->actingAs($this->superAdmin)
            ->get(route('users.index', ['role' => 'admin']))
            ->assertOk()
            ->assertSee('College Administrators')
            ->assertSee('College of Education');
    }

    public function test_a_college_administrator_needs_a_college_and_no_one_else_keeps_one(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('users.store'), $this->account(['role' => User::ROLE_COLLEGE_ADMIN]))
            ->assertSessionHasErrors('college_id');

        $this->actingAs($this->superAdmin)
            ->post(route('users.store'), $this->account(['role' => User::ROLE_SUPER_ADMIN, 'college_id' => $this->coe->id]))
            ->assertSessionHasNoErrors();

        $this->assertNull(User::where('employee_student_id', 'NEW-001')->sole()->college_id);
    }

    public function test_the_super_administrator_can_deactivate_and_delete_a_college_administrator(): void
    {
        $this->actingAs($this->superAdmin)->patch(route('users.active', $this->casAdmin))->assertSessionHas('success');
        $this->assertFalse($this->casAdmin->fresh()->is_active);

        $this->actingAs($this->superAdmin)->delete(route('users.destroy', $this->casAdmin))->assertSessionHas('success');
        $this->assertModelMissing($this->casAdmin);
    }

    public function test_a_college_with_administrators_cannot_be_deleted(): void
    {
        $this->records['cas']['program']->delete();

        $this->actingAs($this->superAdmin)
            ->delete(route('colleges.destroy', $this->cas))
            ->assertSessionHas('error', 'This college cannot be deleted because it has College Administrator accounts. Delete or reassign them first.');

        $this->assertModelExists($this->cas);
    }

    // ------------------------------------------------------------ Campuses, rooms and colleges

    public function test_a_college_administrator_can_view_every_room_but_not_change_them(): void
    {
        $this->actingAs($this->casAdmin)
            ->get(route('classrooms.index'))
            ->assertOk()
            ->assertSee($this->records['coe']['room']->room_name)
            ->assertSee('Only the Super Administrator can change them.')
            ->assertDontSee('+ Campus')
            ->assertDontSee('action="'.route('rooms.destroy', $this->records['cas']['room']).'"', false);

        $this->actingAs($this->casAdmin)
            ->get(route('rooms.show', $this->records['coe']['room']))
            ->assertOk()
            ->assertDontSee('Edit Room');
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function superAdministratorRequests(): array
    {
        return [
            'add a campus' => ['post', 'campuses.store'],
            'edit a campus' => ['put', 'campuses.update'],
            'delete a campus' => ['delete', 'campuses.destroy'],
            'add a building' => ['post', 'buildings.store'],
            'edit a building' => ['put', 'buildings.update'],
            'delete a building' => ['delete', 'buildings.destroy'],
            'add a floor' => ['post', 'floors.store'],
            'delete a floor' => ['delete', 'floors.destroy'],
            'add rooms' => ['post', 'rooms.store'],
            'edit a room' => ['put', 'rooms.update'],
            'delete a room' => ['delete', 'rooms.destroy'],
            'open a room QR code' => ['get', 'rooms.qr'],
            'replace a room QR code' => ['post', 'rooms.qr.regenerate'],
            'add equipment' => ['post', 'facilities.store'],
            'add a college' => ['post', 'colleges.store'],
            'edit a college' => ['put', 'colleges.update'],
            'delete a college' => ['delete', 'colleges.destroy'],
            'change the current semester' => ['post', 'academic-terms.current'],
        ];
    }

    #[DataProvider('superAdministratorRequests')]
    public function test_a_college_administrator_cannot_manage_campuses_rooms_colleges_or_semesters(string $method, string $route): void
    {
        $room = $this->records['cas']['room'];
        $floor = Floor::factory()->create();

        $parameters = match (explode('.', $route)[0]) {
            'campuses' => Campus::factory()->create(),
            'buildings' => Building::factory()->create(),
            'floors' => $floor,
            'rooms' => $room,
            'colleges' => $this->cas,
            'academic-terms' => AcademicTerm::factory()->create(),
            default => [],
        };

        $this->actingAs($this->casAdmin)
            ->{$method}(str_ends_with($route, '.store') ? route($route) : route($route, $parameters), ['room_name' => 'X', 'campus_name' => 'X', 'college_code' => 'X', 'college_name' => 'X'])
            ->assertForbidden();

        $this->assertModelExists($room);
        $this->assertModelExists($this->cas);
    }

    // ------------------------------------------------------------ Faculty

    public function test_a_college_administrator_sees_and_manages_only_their_faculty(): void
    {
        $own = $this->records['cas']['faculty'];
        $other = $this->records['coe']['faculty'];

        $this->actingAs($this->casAdmin)
            ->get(route('faculties.index'))
            ->assertOk()
            ->assertSee($own->last_name)
            ->assertDontSee($other->last_name);

        $this->actingAs($this->casAdmin)->get(route('faculties.show', $own))->assertOk();
        $this->actingAs($this->casAdmin)->get(route('faculties.show', $other))->assertNotFound();
        $this->actingAs($this->casAdmin)->get(route('faculties.edit', $other))->assertNotFound();
        $this->actingAs($this->casAdmin)->put(route('faculties.update', $other), $other->only(['employee_id', 'first_name', 'last_name']))->assertNotFound();
        $this->actingAs($this->casAdmin)->delete(route('faculties.destroy', $other))->assertNotFound();

        $this->actingAs($this->casAdmin)
            ->put(route('faculties.update', $own), [...$own->only(['employee_id', 'first_name', 'last_name', 'email']), 'department_id' => $this->records['cas']['unit']->id, 'first_name' => 'Renamed'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Renamed', $own->fresh()->first_name);
    }

    public function test_a_college_administrator_adds_faculty_to_their_own_units_only(): void
    {
        $details = ['employee_id' => 'FAC-NEW', 'first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => 'ana@lnu.edu.ph'];

        $this->actingAs($this->casAdmin)
            ->post(route('faculties.store'), [...$details, 'department_id' => $this->records['coe']['unit']->id])
            ->assertSessionHasErrors(['department_id' => 'Choose one from your college.']);

        $this->actingAs($this->casAdmin)
            ->post(route('faculties.store'), $details)
            ->assertSessionHasErrors(['department_id' => 'Choose the faculty unit.']);

        $this->actingAs($this->casAdmin)
            ->post(route('faculties.store'), [...$details, 'department_id' => $this->records['cas']['unit']->id])
            ->assertSessionHasNoErrors();

        $this->assertSame($this->records['cas']['unit']->id, Faculty::where('employee_id', 'FAC-NEW')->sole()->department_id);
    }

    // ------------------------------------------------------------ Programs and subjects

    public function test_a_college_administrators_programs_stay_in_their_college(): void
    {
        $this->actingAs($this->casAdmin)
            ->post(route('programs.store'), ['college_id' => $this->coe->id, 'program_code' => 'BSBio', 'program_name' => 'Biology'])
            ->assertSessionHasNoErrors();

        $this->assertSame($this->cas->id, Program::where('program_code', 'BSBio')->sole()->college_id);

        $other = $this->records['coe']['program'];
        $this->actingAs($this->casAdmin)->put(route('programs.update', $other), ['program_code' => 'X', 'program_name' => 'X'])->assertNotFound();
        $this->actingAs($this->casAdmin)->delete(route('programs.destroy', $other))->assertNotFound();
        $this->actingAs($this->casAdmin)->get(route('programs.subjects.edit', $other))->assertNotFound();
        $this->actingAs($this->casAdmin)->get(route('programs.subjects.edit', $this->records['cas']['program']))->assertOk();
    }

    public function test_a_college_administrator_sees_only_their_programs_and_subjects(): void
    {
        $this->actingAs($this->casAdmin)
            ->get(route('curriculum.index', ['college' => $this->coe->id]))
            ->assertOk()
            ->assertViewHas('tabs', fn ($tabs) => $tabs->pluck('key')->all() === [(string) $this->cas->id])
            ->assertSee($this->records['cas']['subject']->subject_code)
            ->assertDontSee($this->records['coe']['subject']->subject_code)
            ->assertDontSee('+ College');
    }

    public function test_a_college_administrators_subjects_belong_to_their_programs(): void
    {
        $subject = ['subject_code' => 'IT 101', 'subject_name' => 'Intro'];

        $this->actingAs($this->casAdmin)->post(route('subjects.store'), $subject)->assertSessionHasErrors('programs');
        $this->actingAs($this->casAdmin)->post(route('subjects.store'), [...$subject, 'programs' => [$this->records['coe']['program']->id]])->assertSessionHasErrors('programs.0');
        $this->actingAs($this->casAdmin)->post(route('subjects.store'), [...$subject, 'programs' => [$this->records['cas']['program']->id]])->assertSessionHasNoErrors();

        $other = $this->records['coe']['subject'];
        $this->actingAs($this->casAdmin)->put(route('subjects.update', $other), [...$subject, 'programs' => [$this->records['cas']['program']->id]])->assertNotFound();
        $this->actingAs($this->casAdmin)->delete(route('subjects.destroy', $other))->assertNotFound();
    }

    public function test_a_shared_subject_keeps_the_other_colleges_programs(): void
    {
        $shared = Subject::factory()->create(['subject_code' => 'GE 1']);
        $shared->programs()->attach([$this->records['cas']['program']->id, $this->records['coe']['program']->id]);

        $this->actingAs($this->casAdmin)
            ->put(route('subjects.update', $shared), ['subject_code' => 'GE 1', 'subject_name' => 'Renamed', 'programs' => [$this->records['cas']['program']->id]])
            ->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(
            [$this->records['cas']['program']->id, $this->records['coe']['program']->id],
            $shared->programs()->pluck('programs.id')->all(),
        );

        $this->actingAs($this->casAdmin)
            ->delete(route('subjects.destroy', $shared))
            ->assertSessionHas('error', 'This subject is also in programs of another college, so it cannot be deleted. Remove it from your programs instead.');
        $this->assertModelExists($shared);
    }

    // ------------------------------------------------------------ Sections

    public function test_a_college_administrators_sections_are_in_their_programs(): void
    {
        $this->actingAs($this->casAdmin)
            ->post(route('sections.store'), ['section_name' => 'AI41', 'program_id' => $this->records['coe']['program']->id])
            ->assertSessionHasErrors(['program_id' => 'Choose one from your college.']);

        $this->actingAs($this->casAdmin)
            ->post(route('sections.store'), ['section_name' => 'AI41'])
            ->assertSessionHasErrors('program_id');

        $this->actingAs($this->casAdmin)
            ->post(route('sections.store'), ['section_name' => 'AI41', 'program_id' => $this->records['cas']['program']->id])
            ->assertSessionHasNoErrors();

        $other = $this->records['coe']['section'];
        $this->actingAs($this->casAdmin)->put(route('sections.update', $other), ['section_name' => 'X'])->assertNotFound();
        $this->actingAs($this->casAdmin)->delete(route('sections.destroy', $other))->assertNotFound();
    }

    // ------------------------------------------------------------ Class sessions and teaching loads

    public function test_a_college_administrator_sees_and_manages_only_their_classes(): void
    {
        $own = $this->records['cas']['class'];
        $other = $this->records['coe']['class'];

        $this->actingAs($this->casAdmin)
            ->get(route('schedules.index'))
            ->assertOk()
            ->assertViewHas('schedules', fn ($schedules) => $schedules->pluck('id')->all() === [$own->id])
            ->assertViewHas('faculties', fn ($faculties) => $faculties->pluck('id')->all() === [$this->records['cas']['faculty']->id]);

        $this->actingAs($this->casAdmin)->get(route('schedules.edit', $other))->assertNotFound();
        $this->actingAs($this->casAdmin)->put(route('schedules.update', $other), $this->classDetails('coe'))->assertNotFound();
        $this->actingAs($this->casAdmin)->delete(route('schedules.destroy', $other))->assertNotFound();

        $this->actingAs($this->casAdmin)->delete(route('schedules.destroy', $own))->assertSessionHas('success');
        $this->assertModelMissing($own);
    }

    public function test_a_college_administrators_class_is_for_their_faculty_or_their_section(): void
    {
        $this->actingAs($this->casAdmin)
            ->post(route('schedules.store'), $this->classDetails('coe'))
            ->assertSessionHasErrors(['faculty_id' => 'Choose a faculty member of your college, or a section of one of your programs.']);

        // Another college's faculty member teaching one of their sections.
        $this->actingAs($this->casAdmin)
            ->post(route('schedules.store'), [...$this->classDetails('coe'), 'section_id' => $this->records['cas']['section']->id])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->casAdmin)
            ->post(route('schedules.store'), [...$this->classDetails('cas'), 'days' => ['W']])
            ->assertSessionHasNoErrors();

        $this->assertSame(4, ClassSession::count());
    }

    public function test_a_college_administrator_uploads_teaching_loads_for_their_faculty_only(): void
    {
        $this->actingAs($this->casAdmin)
            ->post(route('schedules.import.preview'), ['faculty_id' => $this->records['coe']['faculty']->id, 'mode' => 'add'])
            ->assertSessionHasErrors(['faculty_id' => 'Choose one from your college.']);
    }

    // ------------------------------------------------------------ Room issues and maintenance

    public function test_a_college_administrator_handles_issues_of_rooms_their_classes_use(): void
    {
        $own = RoomIssue::factory()->create(['room_id' => $this->records['cas']['room']->id]);
        $other = RoomIssue::factory()->create(['room_id' => $this->records['coe']['room']->id]);

        $this->actingAs($this->casAdmin)
            ->get(route('room-issues.index'))
            ->assertOk()
            ->assertViewHas('issues', fn ($issues) => $issues->pluck('id')->all() === [$own->id]);

        $this->actingAs($this->casAdmin)->get(route('room-issues.show', $own))->assertOk();
        $this->actingAs($this->casAdmin)->get(route('room-issues.show', $other))->assertNotFound();
        $this->actingAs($this->casAdmin)->put(route('room-issues.update', $other), ['status' => RoomIssue::STATUS_ACKNOWLEDGED])->assertNotFound();
        $this->actingAs($this->casAdmin)->get(route('room-issues.photo', $other))->assertForbidden();

        $this->actingAs($this->casAdmin)->post(route('rooms.maintenance.store', $this->records['coe']['room']))->assertNotFound();
        $this->actingAs($this->casAdmin)->post(route('rooms.maintenance.store', $this->records['cas']['room']))->assertSessionHas('success');
        $this->assertTrue($this->records['cas']['room']->fresh()->isUnderMaintenance());

        $this->actingAs($this->casAdmin)
            ->get(route('reports.maintenance', ['type' => 'maintenance']))
            ->assertOk()
            ->assertViewHas('records', fn ($records) => $records->pluck('room_id')->all() === [$this->records['cas']['room']->id]);
    }

    public function test_a_reported_issue_notifies_the_super_administrator_and_the_rooms_college_administrators(): void
    {
        Notification::fake();

        $coeAdmin = User::factory()->collegeAdmin($this->coe)->create();
        $reporter = User::factory()->faculty()->create();

        $this->actingAs($reporter)
            ->post(route('faculty.issues.store'), ['room_id' => $this->records['cas']['room']->id, 'category' => 'furniture', 'description' => 'Broken chair'])
            ->assertSessionHasNoErrors();

        Notification::assertSentTo([$this->superAdmin, $this->casAdmin], RoomIssueReported::class);
        Notification::assertNotSentTo($coeAdmin, RoomIssueReported::class);
    }

    // ------------------------------------------------------------ Accounts

    public function test_a_college_administrator_manages_only_their_colleges_faculty_and_student_accounts(): void
    {
        $ownFacultyAccount = User::factory()->faculty()->create();
        $this->records['cas']['faculty']->update(['user_id' => $ownFacultyAccount->id]);
        $otherStudent = User::factory()->student()->create(['program_id' => $this->records['coe']['program']->id]);

        // No Administrators page: the faculty page opens instead.
        $this->actingAs($this->casAdmin)
            ->get(route('users.index', ['role' => 'admin']))
            ->assertOk()
            ->assertViewHas('role', 'faculty')
            ->assertViewHas('users', fn ($users) => $users->pluck('id')->all() === [$ownFacultyAccount->id])
            ->assertDontSee($this->superAdmin->email);

        $this->actingAs($this->casAdmin)->get(route('users.edit', $ownFacultyAccount))->assertOk();
        $this->actingAs($this->casAdmin)->get(route('users.edit', $otherStudent))->assertNotFound();
        $this->actingAs($this->casAdmin)->get(route('users.edit', $this->superAdmin))->assertNotFound();
        $this->actingAs($this->casAdmin)->patch(route('users.active', $otherStudent))->assertNotFound();
        $this->actingAs($this->casAdmin)->delete(route('users.destroy', $otherStudent))->assertNotFound();
    }

    public function test_a_college_administrator_cannot_create_administrator_accounts(): void
    {
        foreach ([User::ROLE_SUPER_ADMIN, User::ROLE_COLLEGE_ADMIN] as $role) {
            $this->actingAs($this->casAdmin)
                ->post(route('users.store'), $this->account(['role' => $role, 'college_id' => $this->cas->id]))
                ->assertSessionHasErrors('role');
        }

        $this->assertSame(0, User::where('employee_student_id', 'NEW-001')->count());
    }

    public function test_a_college_administrators_students_are_in_their_programs(): void
    {
        $student = $this->account(['role' => 'student', 'employee_student_id' => '2409999']);

        $this->actingAs($this->casAdmin)->post(route('users.store'), $student)->assertSessionHasErrors('program_id');
        $this->actingAs($this->casAdmin)->post(route('users.store'), [...$student, 'program_id' => $this->records['coe']['program']->id])->assertSessionHasErrors('program_id');
        $this->actingAs($this->casAdmin)->post(route('users.store'), [...$student, 'program_id' => $this->records['cas']['program']->id])->assertSessionHasNoErrors();

        $this->assertSame($this->records['cas']['program']->id, User::where('employee_student_id', '2409999')->sole()->program_id);
    }

    // ------------------------------------------------------------ Dashboard, menu and devices

    public function test_the_college_administrators_dashboard_and_top_bar_name_their_college(): void
    {
        $this->actingAs($this->casAdmin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('COLLEGE OF ARTS AND SCIENCES')
            ->assertSee('CAS Administrator')
            ->assertViewHas('recentSessions', fn ($sessions) => $sessions->pluck('id')->all() === [$this->records['cas']['class']->id]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function administratorRoles(): array
    {
        return ['super administrator' => ['superAdmin'], 'college administrator' => ['casAdmin']];
    }

    #[DataProvider('administratorRoles')]
    public function test_both_administrator_roles_are_signed_out_on_a_phone(string $account): void
    {
        $this->actingAs($this->{$account})
            ->withHeader('User-Agent', self::IPHONE)
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => EnsureAdminUsesComputer::MESSAGE]);

        $this->assertGuest();
    }

    #[DataProvider('administratorRoles')]
    public function test_both_administrator_roles_cannot_sign_in_on_a_phone(string $account): void
    {
        $this->withHeader('User-Agent', self::IPHONE)
            ->post(route('login.submit'), ['email' => $this->{$account}->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => EnsureAdminUsesComputer::MESSAGE]);

        $this->assertGuest();
    }

    /**
     * A new account's details.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function account(array $overrides = []): array
    {
        return [
            'first_name' => 'New',
            'last_name' => 'Account',
            'employee_student_id' => 'NEW-001',
            'email' => 'new.account@lnu.edu.ph',
            ...$overrides,
        ];
    }

    /**
     * A Monday class of one college's faculty member and section.
     *
     * @return array<string, mixed>
     */
    private function classDetails(string $college): array
    {
        return [
            'room_id' => $this->records[$college]['room']->id,
            'faculty_id' => $this->records[$college]['faculty']->id,
            'subject_id' => $this->records[$college]['subject']->id,
            'section_id' => $this->records[$college]['section']->id,
            'days' => ['T'],
            'start_time' => '13:00',
            'end_time' => '14:00',
            'status' => 'active',
        ];
    }
}
