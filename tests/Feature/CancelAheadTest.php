<?php

namespace Tests\Feature;

use App\Models\ClassSession;
use App\Models\Faculty;
use App\Models\RoomSession;
use App\Models\User;
use App\Notifications\UpcomingClassReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CancelAheadTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Faculty $faculty;

    /**
     * Mondays 08:00-10:00.
     */
    private ClassSession $monday;

    /**
     * Thursdays 13:00-14:00.
     */
    private ClassSession $thursday;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // Monday 2026-10-12, 07:00.
        $this->travelTo(Carbon::parse('2026-10-12 07:00:00'));

        $this->user = User::factory()->faculty()->create();
        $this->faculty = Faculty::factory()->for($this->user)->create();
        $this->monday = ClassSession::factory()->for($this->faculty)->create(['day' => 'M']);
        $this->thursday = ClassSession::factory()->for($this->faculty)->create(['day' => 'Th', 'start_time' => '13:00:00', 'end_time' => '14:00:00']);
    }

    /**
     * @param  list<string>  $classes  "id|date"
     */
    private function cancel(array $classes, string $reason = 'On approved leave'): TestResponse
    {
        return $this->actingAs($this->user)->post(route('faculty.cancel-ahead.store'), ['classes' => $classes, 'reason' => $reason]);
    }

    public function test_the_dashboard_and_my_schedule_link_to_it(): void
    {
        $this->actingAs($this->user)->get(route('faculty.dashboard'))->assertSee(route('faculty.cancel-ahead.index'), false);
        $this->actingAs($this->user)->get(route('faculty.schedule.index'))->assertSee(route('faculty.cancel-ahead.index'), false);
    }

    public function test_the_chosen_days_list_their_classes(): void
    {
        $this->actingAs($this->user)
            ->get(route('faculty.cancel-ahead.index', ['from' => '2026-10-15', 'to' => '2026-10-19']))
            ->assertOk()
            ->assertSeeInOrder([
                'Thursday, October 15', $this->thursday->id.'|2026-10-15', $this->thursday->subject->subject_code,
                'Monday, October 19', $this->monday->id.'|2026-10-19', $this->monday->subject->subject_code,
            ], false);
    }

    public function test_a_later_class_is_cancelled_with_the_reason(): void
    {
        $this->cancel([$this->thursday->id.'|2026-10-15'])
            ->assertSessionHas('success', '1 class is cancelled ahead of time. Their rooms will be free for other classes on those days.');

        $this->assertDatabaseHas('room_sessions', [
            'class_session_id' => $this->thursday->id,
            'status' => RoomSession::STATUS_NOT_HELD,
            'reason' => 'On approved leave',
        ]);
        $this->assertSame('2026-10-15 13:00', RoomSession::sole()->started_at->format('Y-m-d H:i'));

        $this->actingAs($this->user)
            ->get(route('faculty.cancel-ahead.index'))
            ->assertSee('Upcoming cancellations')
            ->assertSee('On approved leave');
    }

    public function test_on_its_day_the_class_counts_as_not_held_and_cannot_be_started(): void
    {
        $this->cancel([$this->thursday->id.'|2026-10-15']);

        $this->travelTo(Carbon::parse('2026-10-15 12:55:00'));

        $this->actingAs($this->user)
            ->get(route('faculty.dashboard'))
            ->assertSee('Not Held');

        $this->actingAs($this->user)
            ->post(route('faculty.sessions.store'), ['code' => $this->thursday->room->qr_code])
            ->assertSessionHas('error', "You marked {$this->thursday->subject->subject_code} as not held today, so it can't be started.");

        $this->assertSame(1, RoomSession::count());
    }

    public function test_a_class_cancelled_for_a_later_day_is_still_reminded_today(): void
    {
        Notification::fake();
        $this->cancel([$this->monday->id.'|2026-10-19']);

        $this->travelTo(Carbon::parse('2026-10-12 07:50:00'));
        $this->artisan('roomlink:send-session-reminders')->assertSuccessful();

        Notification::assertSentTo($this->user, UpcomingClassReminder::class);
    }

    public function test_a_cancellation_can_be_restored_before_its_day_but_not_after(): void
    {
        $this->cancel([$this->thursday->id.'|2026-10-15']);
        $cancellation = RoomSession::sole();

        $this->actingAs($this->user)
            ->delete(route('faculty.cancel-ahead.destroy', $cancellation))
            ->assertSessionHas('success', $this->thursday->subject->subject_code.' on Thursday, Oct 15 is restored.');
        $this->assertModelMissing($cancellation);

        $this->cancel([$this->thursday->id.'|2026-10-15']);
        $this->travelTo(Carbon::parse('2026-10-15 09:00:00'));

        $this->actingAs($this->user)
            ->delete(route('faculty.cancel-ahead.destroy', RoomSession::sole()))
            ->assertSessionHas('error', 'A class can only be restored before its day.');
        $this->assertSame(1, RoomSession::count());
    }

    public function test_wrong_days_repeats_other_faculty_and_today_are_refused(): void
    {
        $someoneElses = ClassSession::factory()->create(['day' => 'Th']);

        $this->cancel([$this->thursday->id.'|2026-10-16'])
            ->assertSessionHas('error', $this->thursday->subject->subject_code.' is not scheduled on Friday, Oct 16.');

        $this->cancel([$someoneElses->id.'|2026-10-15', $this->monday->id.'|2026-10-12'])
            ->assertSessionHas('error', 'Nothing was cancelled.');

        $this->cancel([$this->thursday->id.'|2026-10-15']);
        $this->cancel([$this->thursday->id.'|2026-10-15'])
            ->assertSessionHas('error', $this->thursday->subject->subject_code.' is already cancelled on Thursday, Oct 15.');

        $this->actingAs($this->user)
            ->get(route('faculty.cancel-ahead.index', ['from' => '2026-10-12']))
            ->assertSessionHasErrors('from');

        $this->assertSame(1, RoomSession::count());
    }

    public function test_only_the_faculty_member_can_restore_their_cancellation(): void
    {
        $this->cancel([$this->thursday->id.'|2026-10-15']);

        $other = User::factory()->faculty()->create();
        Faculty::factory()->for($other)->create();

        $this->actingAs($other)
            ->delete(route('faculty.cancel-ahead.destroy', RoomSession::sole()))
            ->assertForbidden();
    }
}
