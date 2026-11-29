<?php

namespace Tests\Feature;

use App\Models\Faculty;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class FacultyContactNumberTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_the_faculty_page_keeps_a_contact_number_and_the_account_follows(): void
    {
        $account = User::factory()->faculty()->create(['employee_student_id' => 'FAC300']);
        $faculty = Faculty::factory()->create(['employee_id' => 'FAC300']);

        $this->actingAs(User::factory()->admin()->create())
            ->put(route('faculties.update', $faculty), [
                ...$faculty->only(['employee_id', 'first_name', 'last_name', 'email']),
                'contact_number' => '0917 123 4567',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('0917 123 4567', $faculty->fresh()->contact_number);
        $this->assertSame('0917 123 4567', $account->fresh()->contact_number);
    }

    public function test_a_contact_number_must_be_a_phone_number(): void
    {
        $faculty = Faculty::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->put(route('faculties.update', $faculty), [
                ...$faculty->only(['employee_id', 'first_name', 'last_name', 'email']),
                'contact_number' => 'call me',
            ])
            ->assertSessionHasErrors('contact_number');
    }

    public function test_faculty_changing_their_number_in_my_profile_updates_their_record(): void
    {
        $account = User::factory()->faculty()->create(['employee_student_id' => 'FAC301']);
        $faculty = Faculty::factory()->create(['employee_id' => 'FAC301']);

        $this->actingAs($account->fresh())
            ->patch(route('profile.update'), ['email' => $faculty->email, 'contact_number' => '+63 917 765 4321'])
            ->assertSessionHasNoErrors();

        $this->assertSame('+63 917 765 4321', $faculty->fresh()->contact_number);
        $this->assertSame('+63 917 765 4321', $account->fresh()->contact_number);
    }
}
