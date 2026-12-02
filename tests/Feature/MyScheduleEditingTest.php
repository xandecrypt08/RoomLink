<?php

namespace Tests\Feature;

use App\Models\ClassSession;
use App\Models\Faculty;
use App\Models\Room;
use App\Models\RoomSession;
use App\Models\Section;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MyScheduleEditingTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $user;

    private Faculty $faculty;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->faculty()->create();
        $this->faculty = Faculty::factory()->for($this->user)->create();
        $this->room = Room::factory()->create(['room_name' => 'COMLAB 1']);
        Subject::factory()->create(['subject_code' => 'IT-109', 'subject_name' => 'IT Elective I']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return [
            'subject_code' => 'it 109',
            'section_name' => 'AI21',
            'days' => ['M', 'Th'],
            'start_time' => '08:00',
            'end_time' => '09:30',
            'room_id' => $this->room->id,
            ...$overrides,
        ];
    }

    private function add(array $overrides = []): TestResponse
    {
        return $this->actingAs($this->user)
            ->from(route('faculty.schedule.index'))
            ->post(route('faculty.classes.store'), $this->form($overrides));
    }

    public function test_my_schedule_offers_to_add_edit_and_remove_classes(): void
    {
        $class = ClassSession::factory()->for($this->faculty)->create();

        $this->actingAs($this->user)
            ->get(route('faculty.schedule.index'))
            ->assertOk()
            ->assertSee('+ Add a Class')
            ->assertSee('data-dialog="session"', false)
            ->assertSee('data-record="'.$class->id.'"', false)
            ->assertSee(route('faculty.classes.destroy', $class), false)
            ->assertDontSee('id="faculty_id"', false)
            ->assertDontSee('id="session_status"', false);
    }

    public function test_a_class_is_added_on_every_ticked_day_as_their_own(): void
    {
        $someoneElse = Faculty::factory()->create();

        $this->add(['faculty_id' => $someoneElse->id, 'status' => 'inactive'])
            ->assertRedirect(route('faculty.schedule.index'))
            ->assertSessionHas('success', '2 classes added to your schedule.');

        $classes = ClassSession::all();
        $this->assertEqualsCanonicalizing(['M', 'Th'], $classes->pluck('day')->all());
        $this->assertSame([$this->faculty->id], $classes->pluck('faculty_id')->unique()->values()->all());
        $this->assertSame(['active'], $classes->pluck('status')->unique()->values()->all());
        $this->assertSame('AI21', Section::sole()->section_name);
    }

    public function test_a_room_already_in_use_is_refused(): void
    {
        ClassSession::factory()->create(['room_id' => $this->room->id, 'day' => 'Th', 'start_time' => '09:00:00', 'end_time' => '10:00:00']);

        $this->add()
            ->assertRedirect(route('faculty.schedule.index'))
            ->assertSessionHasErrors('room_id');

        $this->assertSame(1, ClassSession::count());
    }

    public function test_the_live_check_uses_their_own_record(): void
    {
        ClassSession::factory()->for($this->faculty)->create(['day' => 'M', 'start_time' => '08:00:00', 'end_time' => '10:00:00']);

        $this->actingAs($this->user)
            ->postJson(route('faculty.classes.check'), $this->form(['days' => ['M'], 'room_id' => Room::factory()->create()->id]))
            ->assertOk()
            ->assertJsonPath('complete', true)
            ->assertJsonStructure(['conflicts' => ['faculty_id']]);
    }

    public function test_their_class_can_be_edited_but_not_someone_elses(): void
    {
        $mine = ClassSession::factory()->for($this->faculty)->create(['day' => 'M']);
        $theirs = ClassSession::factory()->create(['day' => 'T']);

        $this->actingAs($this->user)
            ->put(route('faculty.classes.update', $mine), $this->form(['days' => ['W'], 'start_time' => '13:00', 'end_time' => '14:00']))
            ->assertRedirect(route('faculty.schedule.index'))
            ->assertSessionHas('success', 'Class updated.');

        $mine->refresh();
        $this->assertSame(['W', '13:00', $this->faculty->id], [$mine->day, $mine->start_time->format('H:i'), $mine->faculty_id]);

        $this->actingAs($this->user)
            ->put(route('faculty.classes.update', $theirs), $this->form(['days' => ['W']]))
            ->assertForbidden();
        $this->actingAs($this->user)
            ->delete(route('faculty.classes.destroy', $theirs))
            ->assertForbidden();
    }

    public function test_removing_a_class_keeps_one_that_was_held_in_the_history(): void
    {
        $never = ClassSession::factory()->for($this->faculty)->create(['day' => 'M']);
        $held = ClassSession::factory()->for($this->faculty)->create(['day' => 'T']);
        RoomSession::factory()->for($held, 'classSession')->for($this->faculty)->ended()->create(['room_id' => $held->room_id]);

        $this->actingAs($this->user)->delete(route('faculty.classes.destroy', $never))->assertSessionHas('success');
        $this->actingAs($this->user)->delete(route('faculty.classes.destroy', $held))->assertSessionHas('success');

        $this->assertModelMissing($never);
        $this->assertSame('inactive', $held->fresh()->status);

        $this->actingAs($this->user)
            ->get(route('faculty.schedule.index'))
            ->assertDontSee('data-record="'.$held->id.'"', false);
    }

    public function test_only_faculty_with_a_record_can_add_classes(): void
    {
        $this->actingAs(User::factory()->faculty()->create())
            ->post(route('faculty.classes.store'), $this->form())
            ->assertForbidden();

        $this->actingAs(User::factory()->student()->create())
            ->post(route('faculty.classes.store'), $this->form())
            ->assertForbidden();
    }
}
