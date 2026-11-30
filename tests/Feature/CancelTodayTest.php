<?php

namespace Tests\Feature;

use App\Models\ClassSession;
use App\Models\Faculty;
use App\Models\RoomSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CancelTodayTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Faculty $faculty;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // Monday 2026-10-12, 11:00.
        $this->travelTo(Carbon::parse('2026-10-12 11:00:00'));

        $this->user = User::factory()->faculty()->create();
        $this->faculty = Faculty::factory()->for($this->user)->create();
    }

    private function todaysClass(string $start, string $end, array $attributes = []): ClassSession
    {
        return ClassSession::factory()->for($this->faculty)->create([
            'day' => 'M',
            'start_time' => $start,
            'end_time' => $end,
            ...$attributes,
        ]);
    }

    public function test_the_dashboard_offers_to_cancel_the_day(): void
    {
        $this->todaysClass('13:00:00', '14:00:00');

        $this->actingAs($this->user)
            ->get(route('faculty.dashboard'))
            ->assertSee(route('faculty.cancel-today.create'), false)
            ->assertSee("Cancel Today's Classes", false);
    }

    public function test_the_form_lists_every_class_still_to_cancel(): void
    {
        $later = $this->todaysClass('13:00:00', '14:00:00');
        $held = $this->todaysClass('07:30:00', '09:00:00');
        RoomSession::factory()->for($held, 'classSession')->for($this->faculty)->ended()->create([
            'room_id' => $held->room_id,
            'started_at' => now()->setTime(7, 30),
        ]);

        $this->actingAs($this->user)
            ->get(route('faculty.cancel-today.create'))
            ->assertOk()
            ->assertSee($later->subject->subject_code)
            ->assertDontSee($held->subject->subject_code)
            ->assertSee('Cancel Today&#039;s Class', false);
    }

    public function test_all_of_todays_classes_are_marked_not_held_with_the_reason(): void
    {
        $missed = $this->todaysClass('08:00:00', '09:00:00');
        $running = $this->todaysClass('10:30:00', '12:00:00');
        $later = $this->todaysClass('13:00:00', '14:00:00');
        $session = RoomSession::factory()->for($running, 'classSession')->for($this->faculty)->create([
            'room_id' => $running->room_id,
            'started_at' => now()->setTime(10, 30),
        ]);
        $tuesday = ClassSession::factory()->for($this->faculty)->create(['day' => 'T']);
        $someoneElses = ClassSession::factory()->create(['day' => 'M', 'start_time' => '13:00:00', 'end_time' => '14:00:00']);

        $this->actingAs($this->user)
            ->post(route('faculty.cancel-today.store'), ['reason' => 'On sick leave'])
            ->assertRedirect(route('faculty.dashboard'))
            ->assertSessionHas('success', fn (string $message) => str_contains($message, '3 classes'));

        foreach ([$missed, $running, $later] as $class) {
            $this->assertDatabaseHas('room_sessions', [
                'class_session_id' => $class->id,
                'status' => RoomSession::STATUS_NOT_HELD,
                'reason' => 'On sick leave',
            ]);
        }

        $this->assertSame(RoomSession::STATUS_NOT_HELD, $session->fresh()->status);
        $this->assertNotNull($session->fresh()->ended_at);
        $this->assertDatabaseMissing('room_sessions', ['class_session_id' => $tuesday->id]);
        $this->assertDatabaseMissing('room_sessions', ['class_session_id' => $someoneElses->id]);
    }

    public function test_a_class_already_held_today_is_left_as_held(): void
    {
        $held = $this->todaysClass('07:30:00', '09:00:00');
        $heldSession = RoomSession::factory()->for($held, 'classSession')->for($this->faculty)->ended()->create([
            'room_id' => $held->room_id,
            'started_at' => now()->setTime(7, 30),
        ]);
        $later = $this->todaysClass('13:00:00', '14:00:00');

        $this->actingAs($this->user)->post(route('faculty.cancel-today.store'), ['reason' => 'Seminar']);

        $this->assertSame(RoomSession::STATUS_ENDED, $heldSession->fresh()->status);
        $this->assertDatabaseHas('room_sessions', ['class_session_id' => $later->id, 'status' => RoomSession::STATUS_NOT_HELD]);
    }

    public function test_a_reason_is_needed(): void
    {
        $this->todaysClass('13:00:00', '14:00:00');

        $this->actingAs($this->user)
            ->post(route('faculty.cancel-today.store'), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->assertDatabaseCount('room_sessions', 0);
    }

    public function test_with_nothing_left_to_cancel_the_faculty_is_told_so(): void
    {
        $this->actingAs($this->user)
            ->get(route('faculty.cancel-today.create'))
            ->assertRedirect(route('faculty.dashboard'))
            ->assertSessionHas('error', 'You have no classes left to cancel today.');

        $this->actingAs($this->user)
            ->get(route('faculty.dashboard'))
            ->assertDontSee(route('faculty.cancel-today.create'), false);
    }

    public function test_only_faculty_can_cancel(): void
    {
        $this->actingAs(User::factory()->student()->create())
            ->post(route('faculty.cancel-today.store'), ['reason' => 'x'])
            ->assertForbidden();
    }
}
