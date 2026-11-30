<?php

namespace Tests\Feature;

use App\Models\Faculty;
use App\Models\RoomIssue;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class DeleteAccountTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    public function test_only_deactivated_accounts_offer_delete(): void
    {
        $active = User::factory()->student()->create();
        $deactivated = User::factory()->student()->deactivated()->create();

        $this->actingAs($this->admin)
            ->get(route('users.index', ['role' => 'student']))
            ->assertSee('action="'.route('users.destroy', $deactivated).'"', false)
            ->assertDontSee('action="'.route('users.destroy', $active).'"', false);
    }

    public function test_an_active_account_cannot_be_deleted(): void
    {
        $active = User::factory()->student()->create();

        $this->actingAs($this->admin)
            ->delete(route('users.destroy', $active))
            ->assertSessionHas('error', 'Only a deactivated account can be deleted. Deactivate it first.');

        $this->assertModelExists($active);
    }

    public function test_a_deleted_accounts_id_number_can_be_given_to_someone_new(): void
    {
        $old = User::factory()->student()->deactivated()->create(['employee_student_id' => '2401361', 'email' => '2401361@lnu.edu.ph']);

        $this->actingAs($this->admin)
            ->delete(route('users.destroy', $old))
            ->assertRedirect(route('users.index', ['role' => 'student']))
            ->assertSessionHas('success', "Account for {$old->full_name} was deleted. Its ID number 2401361 can now be used for a new account.");

        $this->assertModelMissing($old);

        $this->actingAs($this->admin)->post(route('users.store'), [
            'first_name' => 'New',
            'last_name' => 'Student',
            'employee_student_id' => '2401361',
            'email' => '',
            'role' => 'student',
            'password' => 'secret-pass',
            'password_confirmation' => 'secret-pass',
        ])->assertSessionHasNoErrors();

        $this->assertSame('New', User::where('employee_student_id', '2401361')->sole()->first_name);
    }

    public function test_their_faculty_record_and_reported_issues_are_kept(): void
    {
        $account = User::factory()->faculty()->deactivated()->create(['employee_student_id' => 'FAC500']);
        $faculty = Faculty::factory()->create(['employee_id' => 'FAC500']);
        $issue = RoomIssue::factory()->create(['reported_by' => $account->id]);

        $this->actingAs($this->admin)->delete(route('users.destroy', $account))->assertSessionHasNoErrors();

        $this->assertNull($faculty->fresh()->user_id);
        $this->assertSame('Removed account', $issue->fresh()->reporter->full_name);

        $this->actingAs($this->admin)
            ->get(route('room-issues.show', $issue))
            ->assertOk()
            ->assertSee('Removed account');
    }

    public function test_administrators_cannot_delete_themselves(): void
    {
        $this->admin->update(['is_active' => false]);

        $this->actingAs($this->admin)->delete(route('users.destroy', $this->admin));

        $this->assertModelExists($this->admin);
    }
}
