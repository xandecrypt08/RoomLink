<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class FacultyAutoAccountTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function addFaculty(array $overrides = []): TestResponse
    {
        return $this->actingAs($this->admin)->post(route('faculties.store'), [
            'employee_id' => 'FAC100',
            'first_name' => 'Ana',
            'middle_name' => 'B.',
            'last_name' => 'Dela Cruz',
            'email' => 'ana.delacruz@lnu.edu.ph',
            'contact_number' => '0917 123 4567',
            ...$overrides,
        ]);
    }

    public function test_adding_a_faculty_member_makes_their_linked_account(): void
    {
        $unit = Department::factory()->create(['department_name' => 'BSIT Unit Faculty']);

        $this->addFaculty(['department_id' => $unit->id])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Faculty member created with a login account: they sign in with ana.delacruz@lnu.edu.ph and their last name, Dela Cruz, as the password.');

        $faculty = Faculty::where('employee_id', 'FAC100')->sole();
        $account = $faculty->user;

        $this->assertNotNull($account);
        $this->assertSame(
            ['faculty', 'FAC100', 'Ana', 'B.', 'Dela Cruz', 'ana.delacruz@lnu.edu.ph', '0917 123 4567', 'BSIT Unit Faculty'],
            [$account->role, $account->employee_student_id, $account->first_name, $account->middle_name, $account->last_name, $account->email, $account->contact_number, $account->department],
        );
        $this->assertTrue(Hash::check('Dela Cruz', $account->password));
    }

    public function test_they_can_sign_in_with_their_last_name(): void
    {
        $this->addFaculty();
        auth()->logout();

        $this->post(route('login.submit'), ['email' => 'ana.delacruz@lnu.edu.ph', 'password' => 'Dela Cruz'])
            ->assertRedirect(route('faculty.dashboard'));
    }

    public function test_an_existing_faculty_account_with_the_employee_number_is_linked_instead(): void
    {
        $account = User::factory()->faculty()->create(['employee_student_id' => 'FAC100']);

        $this->addFaculty()->assertSessionHasNoErrors();

        $this->assertSame($account->id, Faculty::where('employee_id', 'FAC100')->value('user_id'));
        $this->assertSame(1, User::where('role', 'faculty')->count());
    }

    public function test_an_email_is_needed_and_must_not_belong_to_another_account(): void
    {
        $this->addFaculty(['email' => ''])->assertSessionHasErrors(['email' => 'An email is needed: it is what they sign in with.']);

        User::factory()->student()->create(['email' => 'ana.delacruz@lnu.edu.ph']);
        $this->addFaculty()->assertSessionHasErrors('email');

        User::factory()->student()->create(['employee_student_id' => 'FAC100']);
        $this->addFaculty(['email' => 'other@lnu.edu.ph'])->assertSessionHasErrors('employee_id');

        $this->assertSame(0, Faculty::count());
    }

    public function test_existing_faculty_get_accounts_and_their_last_name_as_the_password(): void
    {
        $withAccount = User::factory()->faculty()->create(['last_name' => 'Reyes']);
        $withoutAccount = Faculty::factory()->create(['employee_id' => 'FAC900', 'last_name' => 'Dela Cruz', 'email' => 'dc@lnu.edu.ph']);
        $withoutEmail = Faculty::factory()->create(['email' => null]);
        $student = User::factory()->student()->create();

        (require database_path('migrations/2026_11_30_101337_reset_faculty_passwords_to_last_name.php'))->up();

        $this->assertTrue(Hash::check('Reyes', $withAccount->fresh()->password));

        $account = $withoutAccount->fresh()->user;
        $this->assertSame(['FAC900', 'dc@lnu.edu.ph', 'faculty'], [$account->employee_student_id, $account->email, $account->role]);
        $this->assertTrue(Hash::check('Dela Cruz', $account->password));

        $this->assertNull($withoutEmail->fresh()->user_id);
        $this->assertTrue(Hash::check('password', $student->fresh()->password));
    }
}
