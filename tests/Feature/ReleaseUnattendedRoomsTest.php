<?php

namespace Tests\Feature;

use App\Actions\ReleaseUnattendedRooms;
use App\Models\ClassSession;
use App\Models\Faculty;
use App\Models\Room;
use App\Models\RoomSession;
use App\Models\TemporaryClassroomRequest;
use App\Models\User;
use App\Notifications\ClassNotStarted;
use App\Notifications\TemporaryClassroomRequested;
use App\Notifications\TemporaryClassroomRequestReviewed;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A room is released when its scheduled faculty member doesn't start the
 * class within the grace period.
 */
class ReleaseUnattendedRoomsTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $user;

    private Faculty $faculty;

    private Room $room;

    private ClassSession $class;

    private User $otherUser;

    private Faculty $otherFaculty;

    protected function setUp(): void
    {
        parent::setUp();

        // Sunday: the class was scheduled before its day.
        $this->travelTo('2026-10-11 12:00:00');

        [$this->user, $this->faculty] = $this->createFacultyMember();
        [$this->otherUser, $this->otherFaculty] = $this->createFacultyMember();
        $this->room = Room::factory()->create(['room_name' => 'Room 301']);

        // Monday, 8:00 AM to 10:00 AM
        $this->class = ClassSession::factory()->for($this->faculty)->create(['room_id' => $this->room->id]);

        $this->travelTo('2026-10-12 08:15:00');
    }

    public function test_class_is_logged_as_not_started_after_the_grace_period(): void
    {
        $this->release();

        $session = RoomSession::sole();

        $this->assertSame(RoomSession::STATUS_NOT_STARTED, $session->status);
        $this->assertSame($this->class->id, $session->class_session_id);
        $this->assertSame($this->room->id, $session->room_id);
        $this->assertSame($this->faculty->id, $session->faculty_id);
        $this->assertNull($session->started_at);
        $this->assertSame('2026-10-12 08:00:00', $session->missed_start_at->format('Y-m-d H:i:s'));
        $this->assertSame(ReleaseUnattendedRooms::REASON, $session->reason);
    }

    public function test_class_is_not_released_during_the_grace_period(): void
    {
        $this->travelTo('2026-10-12 08:14:00');

        $this->release();

        $this->assertDatabaseCount('room_sessions', 0);
    }

    public function test_grace_period_is_configurable(): void
    {
        config(['roomlink.start_grace_minutes' => 30]);

        $this->release();
        $this->assertDatabaseCount('room_sessions', 0);

        $this->travelTo('2026-10-12 08:30:00');

        $this->release();
        $this->assertDatabaseCount('room_sessions', 1);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function sessionsToday(): array
    {
        return [
            'running' => [['status' => RoomSession::STATUS_ACTIVE, 'started_at' => '2026-10-12 07:50:00']],
            'ended early' => [['status' => RoomSession::STATUS_ENDED, 'started_at' => '2026-10-12 08:00:00', 'ended_at' => '2026-10-12 08:10:00']],
            'marked not held or cancelled ahead' => [['status' => RoomSession::STATUS_NOT_HELD, 'started_at' => '2026-10-12 08:00:00']],
        ];
    }

    /**
     * @param  array<string, mixed>  $session
     */
    #[DataProvider('sessionsToday')]
    public function test_class_started_or_cancelled_is_not_released(array $session): void
    {
        RoomSession::factory()->create([
            'class_session_id' => $this->class->id,
            'room_id' => $this->room->id,
            'faculty_id' => $this->faculty->id,
            ...$session,
        ]);

        $this->release();

        $this->assertDatabaseMissing('room_sessions', ['status' => RoomSession::STATUS_NOT_STARTED]);
    }

    public function test_last_weeks_session_does_not_keep_the_room_reserved(): void
    {
        RoomSession::factory()->create([
            'class_session_id' => $this->class->id,
            'status' => RoomSession::STATUS_ENDED,
            'started_at' => '2026-10-05 08:00:00',
            'ended_at' => '2026-10-05 10:00:00',
        ]);

        $this->release();

        $this->assertDatabaseHas('room_sessions', ['status' => RoomSession::STATUS_NOT_STARTED]);
    }

    public function test_class_added_after_it_started_gets_the_whole_grace_period(): void
    {
        $this->class->delete();
        $this->travelTo('2026-10-12 09:00:00');
        ClassSession::factory()->create();

        $this->travelTo('2026-10-12 09:14:00');
        $this->release();
        $this->assertDatabaseCount('room_sessions', 0);

        $this->travelTo('2026-10-12 09:15:00');
        $this->release();
        $this->assertDatabaseCount('room_sessions', 1);
    }

    public function test_class_already_over_is_not_logged(): void
    {
        $this->travelTo('2026-10-12 10:00:00');

        $this->release();

        $this->assertDatabaseCount('room_sessions', 0);
    }

    public function test_inactive_class_and_other_days_are_ignored(): void
    {
        $this->class->update(['status' => 'inactive']);
        ClassSession::factory()->create(['day' => 'T']);
        $this->travelTo('2026-10-12 09:00:00');

        $this->release();

        $this->assertDatabaseCount('room_sessions', 0);
    }

    public function test_running_twice_logs_and_notifies_once(): void
    {
        Notification::fake();

        $this->release();
        $this->travel(5)->minutes();
        $this->release();

        $this->assertDatabaseCount('room_sessions', 1);
        Notification::assertSentToTimes($this->user, ClassNotStarted::class, 1);
    }

    public function test_scheduled_faculty_member_is_notified(): void
    {
        $this->release();

        $message = $this->user->notifications()->where('type', ClassNotStarted::class)->sole()->data['message'];

        $this->assertStringContainsString($this->class->subject->subject_code, $message);
        $this->assertStringContainsString('Room 301', $message);
        $this->assertStringContainsString('8:00 AM', $message);
    }

    public function test_command_is_scheduled_every_minute(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('roomlink:release-unattended-rooms')->assertSuccessful();
    }

    public function test_request_for_a_released_slot_is_approved_at_once(): void
    {
        Notification::fake();
        $this->release();

        $this->requestRoom()->assertSessionHas('success', fn (string $message) => str_contains($message, 'was not started'));

        $this->assertDatabaseHas('temporary_classroom_requests', [
            'requester_id' => $this->otherFaculty->id,
            'scheduled_class_session_id' => $this->class->id,
            'status' => 'approved',
            'decision_note' => ReleaseUnattendedRooms::REQUEST_NOTE,
        ]);
        Notification::assertNotSentTo($this->user, TemporaryClassroomRequested::class);

        $this->start($this->otherUser);

        $this->assertDatabaseHas('room_sessions', [
            'room_id' => $this->room->id,
            'faculty_id' => $this->otherFaculty->id,
            'status' => RoomSession::STATUS_ACTIVE,
        ]);
        $this->assertDatabaseHas('room_sessions', [
            'class_session_id' => $this->class->id,
            'status' => RoomSession::STATUS_NOT_STARTED,
        ]);
    }

    public function test_released_slot_can_be_used_until_it_ends_even_just_before_the_next_class(): void
    {
        ClassSession::factory()->create(['room_id' => $this->room->id, 'start_time' => '10:00', 'end_time' => '12:00']);
        $this->release();
        $this->travelTo('2026-10-12 09:50:00');

        $this->requestRoom();
        $this->start($this->otherUser);

        $this->assertDatabaseHas('room_sessions', ['faculty_id' => $this->otherFaculty->id, 'status' => RoomSession::STATUS_ACTIVE]);
    }

    public function test_requesting_before_the_release_still_asks_the_scheduled_faculty(): void
    {
        $this->requestRoom()->assertSessionHas('success', 'Request submitted. The scheduled faculty has been notified.');

        $this->assertDatabaseHas('temporary_classroom_requests', ['status' => 'pending']);
    }

    public function test_request_is_pending_again_once_the_class_is_started_late(): void
    {
        $this->release();
        $this->start($this->user);

        $this->requestRoom();

        $this->assertDatabaseHas('temporary_classroom_requests', ['requester_id' => $this->otherFaculty->id, 'status' => 'pending']);
    }

    public function test_pending_requests_are_decided_when_the_room_is_released(): void
    {
        [$laterUser, $laterFaculty] = $this->createFacultyMember();
        $first = $this->pendingRequest($this->otherFaculty);
        $this->travel(1)->minutes();
        $second = $this->pendingRequest($laterFaculty);

        $this->release();

        $this->assertSame('approved', $first->refresh()->status);
        $this->assertSame(ReleaseUnattendedRooms::REQUEST_NOTE, $first->decision_note);
        $this->assertSame('rejected', $second->refresh()->status);

        $notice = $this->otherUser->notifications()->where('type', TemporaryClassroomRequestReviewed::class)->sole();
        $this->assertStringContainsString('was approved', $notice->data['message']);
        $notice = $laterUser->notifications()->where('type', TemporaryClassroomRequestReviewed::class)->sole();
        $this->assertStringContainsString('was rejected', $notice->data['message']);

        $this->start($this->otherUser);
        $this->assertDatabaseHas('room_sessions', ['faculty_id' => $this->otherFaculty->id, 'status' => RoomSession::STATUS_ACTIVE]);
    }

    public function test_pending_request_waits_while_the_room_is_under_maintenance(): void
    {
        $request = $this->pendingRequest($this->otherFaculty);
        $this->room->startMaintenance();

        $this->release();
        $this->assertSame('pending', $request->refresh()->status);

        $this->room->endMaintenance();
        $this->release();
        $this->assertSame('approved', $request->refresh()->status);
    }

    public function test_late_faculty_member_can_start_while_the_room_is_free(): void
    {
        $this->release();
        $this->travelTo('2026-10-12 08:40:00');

        $this->actingAs($this->user)->get(route('faculty.sessions.scan', $this->room->qr_code))
            ->assertOk()
            ->assertViewHas('blocker', null);

        $this->start($this->user)->assertSessionHas('success');

        $session = RoomSession::sole();

        $this->assertSame(RoomSession::STATUS_ACTIVE, $session->status);
        $this->assertSame('08:40', $session->started_at->format('H:i'));
        $this->assertTrue($session->wasStartedLate());
        $this->assertNull($session->reason);
        $this->assertSame('occupied', $this->room->refresh()->status);

        // Not released again, and not started again once ended.
        $this->release();
        $this->assertSame(RoomSession::STATUS_ACTIVE, $session->refresh()->status);
        $this->assertDatabaseCount('room_sessions', 1);
    }

    public function test_late_start_is_refused_when_the_room_is_taken(): void
    {
        $this->release();
        $this->requestRoom();
        $this->start($this->otherUser);

        $this->start($this->user)->assertSessionHas('error');

        $this->actingAs($this->user)->get(route('faculty.sessions.scan', $this->room->qr_code))
            ->assertSee("{$this->otherFaculty->full_name} is now using it")
            ->assertSee('Request Another Room')
            ->assertSee(route('faculty.temporary-requests.create', ['class' => $this->class->id]));

        $this->assertSame(1, RoomSession::active()->count());
        $this->assertDatabaseHas('room_sessions', ['class_session_id' => $this->class->id, 'status' => RoomSession::STATUS_NOT_STARTED]);
    }

    public function test_late_class_held_in_another_room_replaces_the_not_started_record(): void
    {
        $this->release();
        $anotherRoom = Room::factory()->create();

        $this->actingAs($this->user)->post(route('faculty.temporary-requests.store'), [
            'room_id' => $anotherRoom->id,
            'requester_class_session_id' => $this->class->id,
            'reason' => 'My room was taken.',
        ]);
        $this->actingAs($this->user)->post(route('faculty.sessions.store'), ['code' => $anotherRoom->qr_code]);

        $session = RoomSession::sole();

        $this->assertSame(RoomSession::STATUS_ACTIVE, $session->status);
        $this->assertSame($anotherRoom->id, $session->room_id);
    }

    public function test_request_form_preselects_the_class_that_lost_its_room(): void
    {
        $this->actingAs($this->user)
            ->get(route('faculty.temporary-requests.create', ['code' => Room::factory()->create()->qr_code, 'class' => $this->class->id]))
            ->assertOk()
            ->assertSeeInOrder(["value=\"{$this->class->id}\"", 'selected'], false);
    }

    public function test_next_class_can_start_early_in_a_released_room(): void
    {
        $next = ClassSession::factory()->for($this->otherFaculty)->create(['room_id' => $this->room->id, 'start_time' => '10:00', 'end_time' => '12:00']);
        $this->release();
        $this->travelTo('2026-10-12 09:50:00');

        $this->start($this->otherUser);

        $this->assertDatabaseHas('room_sessions', ['class_session_id' => $next->id, 'status' => RoomSession::STATUS_ACTIVE]);
    }

    public function test_class_not_started_cannot_be_marked_not_held(): void
    {
        $this->release();

        $this->actingAs($this->user)
            ->post(route('faculty.not-held.store', $this->class), ['reason' => 'I was sick'])
            ->assertSessionHas('error', fn (string $message) => str_contains($message, 'not started'));
    }

    public function test_faculty_dashboard_shows_not_started(): void
    {
        $this->release();

        $this->actingAs($this->user)->get(route('faculty.dashboard'))
            ->assertSee('Not Started')
            ->assertDontSee('Mark Not Held')
            ->assertViewHas('heldTodayCount', 0);
    }

    public function test_students_see_a_released_room_as_free(): void
    {
        $student = User::factory()->create();

        $this->actingAs($student)->get(route('student.dashboard'))
            ->assertViewHas('availability', fn ($rooms) => $rooms[$this->room->id]['free'] === false);

        $this->release();

        $this->actingAs($student)->get(route('student.dashboard'))
            ->assertViewHas('availability', fn ($rooms) => $rooms[$this->room->id]['free'] === true);
    }

    public function test_admin_dashboard_lists_todays_classes_not_started(): void
    {
        $this->release();
        $this->travelTo('2026-10-13 08:00:00');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertViewHas('notStartedToday', fn ($sessions) => $sessions->isEmpty());

        $this->travelTo('2026-10-12 09:00:00');

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertSee('Classes Not Started')
            ->assertSee($this->faculty->full_name)
            ->assertViewHas('notStartedToday', fn ($sessions) => $sessions->count() === 1)
            ->assertViewHas('sessionsToday', 0);
    }

    public function test_college_administrator_sees_only_their_colleges_classes_not_started(): void
    {
        $this->release();

        $this->actingAs(User::factory()->collegeAdmin()->create())->get(route('admin.dashboard'))
            ->assertViewHas('notStartedToday', fn ($sessions) => $sessions->isEmpty());
    }

    /**
     * @return array<string, array{?string, list<string>}>
     */
    public static function outcomes(): array
    {
        return [
            'all' => [null, ['held', 'late', 'missed']],
            'held' => ['held', ['held', 'late']],
            'started late' => ['late', ['late']],
            'not started' => ['not_started', ['missed']],
            'unknown' => ['anything', ['held', 'late', 'missed']],
        ];
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('outcomes')]
    public function test_session_log_is_filtered_by_outcome(?string $outcome, array $expected): void
    {
        $lateClass = ClassSession::factory()->create();
        $ended = ['status' => RoomSession::STATUS_ENDED, 'started_at' => '2026-10-12 08:30:00', 'ended_at' => '2026-10-12 09:00:00'];
        $this->travelTo('2026-10-12 09:00:00');

        $ids = [
            'held' => RoomSession::factory()->create($ended)->id,
            'late' => RoomSession::factory()->create([...$ended, 'class_session_id' => $lateClass->id, 'missed_start_at' => '2026-10-12 08:00:00'])->id,
        ];
        $this->release();
        $ids['missed'] = RoomSession::where('status', RoomSession::STATUS_NOT_STARTED)->sole()->id;

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('reports.utilization', array_filter(['outcome' => $outcome])))
            ->assertOk()
            ->assertViewHas('sessions', fn ($sessions) => $sessions->pluck('id')->sort()->values()->all()
                === collect($expected)->map(fn (string $name) => $ids[$name])->sort()->values()->all())
            ->assertViewHas('minutesByRoom', fn ($rooms) => $rooms->sum('sessions') === count(array_diff($expected, ['missed'])));
    }

    public function test_session_log_export_includes_classes_not_started(): void
    {
        $this->release();

        $csv = $this->actingAs(User::factory()->admin()->create())
            ->get(route('reports.utilization', ['export' => 1]))
            ->streamedContent();

        $this->assertStringContainsString('Not started', $csv);
        $this->assertStringContainsString('2026-10-12 08:00', $csv);
    }

    private function release(): void
    {
        $this->artisan('roomlink:release-unattended-rooms')->assertSuccessful();
    }

    private function start(User $user): TestResponse
    {
        return $this->actingAs($user)->post(route('faculty.sessions.store'), ['code' => $this->room->qr_code]);
    }

    private function requestRoom(): TestResponse
    {
        return $this->actingAs($this->otherUser)->post(route('faculty.temporary-requests.store'), [
            'room_id' => $this->room->id,
            'reason' => 'We need a room.',
        ]);
    }

    private function pendingRequest(Faculty $requester): TemporaryClassroomRequest
    {
        return TemporaryClassroomRequest::factory()->create([
            'requester_id' => $requester->id,
            'room_id' => $this->room->id,
            'scheduled_class_session_id' => $this->class->id,
            'scheduled_faculty_id' => $this->faculty->id,
        ]);
    }

    /**
     * @return array{User, Faculty}
     */
    private function createFacultyMember(): array
    {
        $user = User::factory()->faculty()->create();

        return [$user, Faculty::factory()->for($user)->create()];
    }
}
