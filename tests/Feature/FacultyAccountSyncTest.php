<?php

namespace Tests\Feature;

use App\Models\Faculty;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class FacultyAccountSyncTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $admin;

    private User $account;

    private Faculty $faculty;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->account = User::factory()->faculty()->create(['employee_student_id' => 'FAC001', 'email' => 'fac@roomlink.test', 'first_name' => 'Test']);
        $this->faculty = Faculty::factory()->create(['employee_id' => 'FAC001', 'email' => 'janine@lnu.edu.ph', 'first_name' => 'Janine', 'last_name' => 'Memoracion', 'department' => 'CAS']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function facultyForm(array $overrides = []): array
    {
        return [...$this->faculty->only(['employee_id', 'first_name', 'middle_name', 'last_name', 'email', 'department']), ...$overrides];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function accountForm(array $overrides = []): array
    {
        return [
            'first_name' => 'Someone',
            'middle_name' => '',
            'last_name' => 'Else',
            'employee_student_id' => 'FAC999',
            'email' => 'else@lnu.edu.ph',
            'department' => 'Other',
            'role' => 'faculty',
            'faculty_id' => $this->faculty->id,
            ...$overrides,
        ];
    }

    public function test_a_linked_account_takes_the_faculty_records_details(): void
    {
        $this->assertSame($this->account->id, $this->faculty->user_id);

        $this->assertSame(
            ['FAC001', 'janine@lnu.edu.ph', 'Janine', 'Memoracion', 'CAS'],
            [$this->account->fresh()->employee_student_id, $this->account->fresh()->email, $this->account->fresh()->first_name, $this->account->fresh()->last_name, $this->account->fresh()->department],
        );
    }

    public function test_editing_the_faculty_record_updates_the_account(): void
    {
        $this->actingAs($this->admin)
            ->put(route('faculties.update', $this->faculty), $this->facultyForm(['employee_id' => 'FAC002', 'last_name' => 'Reyes', 'email' => 'reyes@lnu.edu.ph']))
            ->assertSessionHas('success', 'Faculty member updated successfully. Their login account was updated to match.');

        $account = $this->account->fresh();
        $this->assertSame(['FAC002', 'Reyes', 'reyes@lnu.edu.ph'], [$account->employee_student_id, $account->last_name, $account->email]);
    }

    public function test_the_account_form_cannot_make_them_differ(): void
    {
        $this->actingAs($this->admin)
            ->put(route('users.update', $this->account), $this->accountForm())
            ->assertSessionHasNoErrors();

        $account = $this->account->fresh();
        $this->assertSame(['FAC001', 'janine@lnu.edu.ph', 'Janine', 'Memoracion', 'CAS'], [$account->employee_student_id, $account->email, $account->first_name, $account->last_name, $account->department]);
    }

    public function test_an_unlinked_account_keeps_what_was_typed(): void
    {
        $this->actingAs($this->admin)
            ->put(route('users.update', $this->account), $this->accountForm(['faculty_id' => '']))
            ->assertSessionHasNoErrors();

        $this->assertSame('FAC999', $this->account->fresh()->employee_student_id);
        $this->assertNull($this->faculty->fresh()->user_id);
    }

    public function test_linking_an_account_to_another_record_copies_that_record(): void
    {
        $other = Faculty::factory()->create(['employee_id' => 'FAC777', 'email' => 'cruz@lnu.edu.ph', 'last_name' => 'Cruz']);

        $this->actingAs($this->admin)
            ->put(route('users.update', $this->account), $this->accountForm(['faculty_id' => $other->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame(['FAC777', 'cruz@lnu.edu.ph', 'Cruz'], [$this->account->fresh()->employee_student_id, $this->account->fresh()->email, $this->account->fresh()->last_name]);
    }

    public function test_details_another_account_uses_are_refused(): void
    {
        User::factory()->create(['employee_student_id' => '2024-0001', 'email' => 'taken@lnu.edu.ph']);

        $this->actingAs($this->admin)
            ->put(route('faculties.update', $this->faculty), $this->facultyForm(['employee_id' => '2024-0001', 'email' => 'taken@lnu.edu.ph']))
            ->assertSessionHasErrors(['employee_id', 'email']);

        $this->assertSame('FAC001', $this->faculty->fresh()->employee_id);

        $other = Faculty::factory()->create(['employee_id' => 'FAC555', 'email' => 'taken@lnu.edu.ph']);

        $this->actingAs($this->admin)
            ->put(route('users.update', $this->account), $this->accountForm(['faculty_id' => $other->id]))
            ->assertSessionHasErrors('faculty_id');
    }

    public function test_a_faculty_record_without_an_email_keeps_the_accounts(): void
    {
        $this->faculty->update(['email' => null]);

        $this->assertSame('janine@lnu.edu.ph', $this->account->fresh()->email);
    }

    public function test_the_account_form_shows_the_records_details_as_fixed(): void
    {
        $this->actingAs($this->admin)
            ->get(route('users.edit', $this->account))
            ->assertOk()
            ->assertSee('data-details=', false)
            ->assertSee('then follow the Faculty page');

        $this->actingAs($this->admin)
            ->get(route('faculties.edit', $this->faculty))
            ->assertSee('Saving here also updates its name, employee number, email and department.');
    }

    public function test_a_faculty_member_changing_their_email_keeps_both_the_same(): void
    {
        $this->actingAs($this->account->fresh())
            ->patch(route('profile.update'), ['email' => 'new@lnu.edu.ph', 'contact_number' => ''])
            ->assertSessionHasNoErrors();

        $this->assertSame('new@lnu.edu.ph', $this->faculty->fresh()->email);
        $this->assertSame('new@lnu.edu.ph', $this->account->fresh()->email);
    }
}
