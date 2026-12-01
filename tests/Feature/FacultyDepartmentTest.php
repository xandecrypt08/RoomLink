<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class FacultyDepartmentTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    public function test_the_seeder_adds_every_unit_once(): void
    {
        $this->seed(DepartmentSeeder::class);
        $this->seed(DepartmentSeeder::class);

        $units = fn (string $code) => Department::whereRelation('college', 'college_code', $code)->count();

        $this->assertSame([12, 8, 3], [$units('COE'), $units('CAS'), $units('CME')]);
        $this->assertSame(
            'Secondary Education Faculty',
            Department::where('department_name', 'BSED-Mathematics Unit')->value('department_group'),
        );
        $this->assertNull(Department::where('department_name', 'BSIT Unit Faculty')->value('department_group'));
    }

    public function test_faculty_are_listed_under_their_college_group_and_unit(): void
    {
        $this->seed(DepartmentSeeder::class);
        $bsit = Department::where('department_name', 'BSIT Unit Faculty')->sole();
        $math = Department::where('department_name', 'BSED-Mathematics Unit')->sole();

        Faculty::factory()->create(['last_name' => 'Diocton', 'department_id' => $bsit->id]);
        Faculty::factory()->create(['last_name' => 'Reyes', 'department_id' => $math->id]);
        Faculty::factory()->create(['last_name' => 'Cruz', 'department' => 'Typed before']);

        $coe = $math->college_id;
        $cas = $bsit->college_id;

        // One tab per college, plus one for faculty not in a unit yet.
        $this->actingAs($this->admin)
            ->get(route('faculties.index'))
            ->assertOk()
            ->assertSeeInOrder(['COE', 'CAS', 'CME', 'Not in a unit yet'])
            ->assertSeeInOrder([
                'College of Education',
                'Elementary Education Faculty',
                'BEED Unit',
                'Secondary Education Faculty',
                'BSED-Mathematics Unit',
                'Reyes',
            ])
            ->assertDontSee('Diocton')
            ->assertSee('1 faculty member');

        $this->actingAs($this->admin)
            ->get(route('faculties.index', ['college' => $cas]))
            ->assertSeeInOrder(['College of Arts and Sciences', 'BSIT Unit Faculty', 'Diocton'])
            ->assertDontSee('Reyes');

        $this->actingAs($this->admin)
            ->get(route('faculties.index', ['college' => 'none']))
            ->assertSeeInOrder(['Not in a unit yet', 'Cruz', 'Typed before']);

        $this->assertNotSame($coe, $cas);
    }

    public function test_a_unit_can_be_chosen_and_names_the_department(): void
    {
        $unit = Department::factory()->create(['department_name' => 'BSIT Unit Faculty']);

        $this->actingAs($this->admin)
            ->get(route('faculties.create', ['department_id' => $unit->id]))
            ->assertSee('<option value="'.$unit->id.'" selected', false);

        $this->actingAs($this->admin)
            ->post(route('faculties.store'), [
                'employee_id' => 'FAC100',
                'first_name' => 'Ana',
                'last_name' => 'Santos',
                'email' => 'ana.santos@lnu.edu.ph',
                'department_id' => $unit->id,
            ])
            ->assertRedirect(route('faculties.index', ['college' => $unit->college_id]).'#unit-'.$unit->id);

        $faculty = Faculty::where('employee_id', 'FAC100')->sole();
        $this->assertSame([$unit->id, 'BSIT Unit Faculty'], [$faculty->department_id, $faculty->department]);
    }

    public function test_the_linked_account_shows_the_units_name(): void
    {
        $unit = Department::factory()->create(['department_name' => 'BLIS Unit Faculty']);
        $account = User::factory()->faculty()->create(['employee_student_id' => 'FAC200']);
        $faculty = Faculty::factory()->create(['employee_id' => 'FAC200', 'email' => null]);

        $this->actingAs($this->admin)
            ->put(route('faculties.update', $faculty), [
                ...$faculty->only(['employee_id', 'first_name', 'last_name']),
                'department_id' => $unit->id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('BLIS Unit Faculty', $account->fresh()->department);
    }

    public function test_leaving_the_unit_empty_keeps_what_was_typed_before(): void
    {
        $faculty = Faculty::factory()->create(['department' => 'College of Arts and Sciences (IT)']);

        $this->actingAs($this->admin)
            ->get(route('faculties.edit', $faculty))
            ->assertSee('Department typed before: College of Arts and Sciences (IT)');

        $this->actingAs($this->admin)
            ->put(route('faculties.update', $faculty), [
                ...$faculty->only(['employee_id', 'first_name', 'last_name', 'email']),
                'department_id' => '',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('College of Arts and Sciences (IT)', $faculty->fresh()->department);
    }

    public function test_a_unit_that_does_not_exist_is_refused(): void
    {
        $faculty = Faculty::factory()->create();

        $this->actingAs($this->admin)
            ->put(route('faculties.update', $faculty), [
                ...$faculty->only(['employee_id', 'first_name', 'last_name', 'email']),
                'department_id' => 999,
            ])
            ->assertSessionHasErrors('department_id');
    }

    public function test_deleting_a_college_moves_its_faculty_out_of_their_unit(): void
    {
        $college = College::factory()->create();
        $faculty = Faculty::factory()->create(['department_id' => Department::factory()->for($college)->create()->id]);

        $college->delete();

        $this->assertNull($faculty->fresh()->department_id);
    }
}
