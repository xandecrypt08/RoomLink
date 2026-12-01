<?php

namespace App\Http\Controllers;

use App\Models\ClassSession;
use App\Models\Faculty;
use App\Models\Room;
use App\Models\Section;
use App\Support\SelectedTerm;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * The week of a room, section or faculty member as a timetable. Students see
 * rooms and sections only.
 */
class TimetableController extends Controller
{
    public function __invoke(Request $request): View
    {
        $types = ['room' => 'Room', 'section' => 'Section'];

        if (! $request->user()->isStudent()) {
            $types['faculty'] = 'Faculty';
        }

        $type = array_key_exists((string) $request->query('type'), $types) ? $request->query('type') : 'room';
        $groups = $this->options($type);
        $options = $groups->collapseWithKeys();
        $id = $request->integer('id') ?: null;
        $name = $options->get($id);

        $classes = $name === null ? collect() : ClassSession::with(['room', 'faculty', 'subject', 'section'])
            ->inTerm(SelectedTerm::get())
            ->where("{$type}_id", $id)
            ->where('status', 'active')
            ->orderedByWeek()
            ->get();

        return view('timetable.index', [
            'types' => $types,
            'type' => $type,
            'groups' => $groups,
            'id' => $name === null ? null : $id,
            'name' => $name,
            'classes' => $classes,
            'term' => SelectedTerm::get(),
        ]);
    }

    /**
     * What can be chosen, by ID, in groups: sections by program, faculty by
     * department or unit. Rooms are one list (an empty group name).
     *
     * @return Collection<string, Collection<int, string>>
     */
    private function options(string $type): Collection
    {
        return match ($type) {
            'room' => collect(['' => Room::with('floor.building')->orderBy('room_name')->get()
                ->mapWithKeys(fn (Room $room) => [$room->id => $room->room_name.($room->floor?->building ? ' · '.$room->floor->building->building_name : '')])]),
            'section' => Section::with('program.college')->orderBy('section_name')->get()
                ->sortBy(fn (Section $section) => [$section->program === null ? 1 : 0, $section->program?->college_id, $section->program?->program_code])
                ->groupBy(fn (Section $section) => $section->program
                    ? $section->program->program_code.' · '.$section->program->program_name
                    : 'Program not set')
                ->map(fn (Collection $sections) => $sections->mapWithKeys(fn (Section $section) => [$section->id => $section->section_name])),
            'faculty' => Faculty::with('departmentUnit.college')->orderBy('last_name')->orderBy('first_name')->get()
                ->sortBy(fn (Faculty $faculty) => [$faculty->departmentUnit === null ? 1 : 0, $faculty->departmentUnit?->college_id, $faculty->department_id])
                ->groupBy(fn (Faculty $faculty) => $faculty->departmentUnit
                    ? $faculty->departmentUnit->college->college_code.' · '.$faculty->departmentUnit->department_name
                    : 'Not in a unit yet')
                ->map(fn (Collection $faculties) => $faculties->mapWithKeys(fn (Faculty $faculty) => [$faculty->id => "{$faculty->last_name}, {$faculty->first_name}"])),
        };
    }
}
