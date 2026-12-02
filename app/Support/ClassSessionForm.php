<?php

namespace App\Support;

use App\Models\ClassSession;
use App\Models\Room;
use App\Models\Section;
use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The class form shared by Class Sessions (administrators) and My Schedule
 * (faculty, for their own classes): reading what was submitted, creating a
 * subject or section typed in for the first time, checking for conflicts, and
 * saving a class on every ticked day.
 */
class ClassSessionForm
{
    /**
     * The submitted class. Subject and section are given by ID or typed in;
     * a typed one that already exists is reused.
     *
     * @return array<string, mixed>
     */
    public function validated(Request $request): array
    {
        if (! $request->has('days') && $request->filled('day')) {
            $request->merge(['days' => [$request->input('day')]]);
        }

        $class = $request->validate([
            'room_id' => ['required', 'exists:rooms,id'],
            'faculty_id' => ['required', 'exists:faculties,id'],
            'subject_id' => ['required_without:subject_code', 'nullable', 'exists:subjects,id'],
            'subject_code' => ['required_without:subject_id', 'nullable', 'string', 'max:50'],
            'subject_name' => ['nullable', 'string', 'max:150'],
            'section_id' => ['required_without:section_name', 'nullable', 'exists:sections,id'],
            'section_name' => ['required_without:section_id', 'nullable', 'string', 'max:100'],
            'days' => ['required', 'array'],
            'days.*' => ['distinct', Rule::in(array_keys(ClassSession::DAY_NAMES))],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'status' => ['required', 'in:active,inactive'],
            'description' => ['nullable', 'string', 'max:500'],
        ], [
            'days.required' => 'Choose at least one day.',
            'subject_code.required_without' => 'Enter the course number.',
            'section_name.required_without' => 'Enter the section.',
        ], [
            'room_id' => 'room',
            'faculty_id' => 'faculty member',
        ]);

        $class['days'] = array_values($class['days']);

        // Stored as H:i:s so times compare correctly in every database.
        $class['start_time'] .= ':00';
        $class['end_time'] .= ':00';

        if (empty($class['subject_id'])) {
            $code = Subject::normalizeCode($class['subject_code']);

            $class['subject_code'] = $code;
            $class['subject_id'] = Subject::all(['id', 'subject_code'])
                ->first(fn (Subject $subject) => Subject::normalizeCode($subject->subject_code) === $code)?->id;

            if ($class['subject_id'] === null && blank($class['subject_name'] ?? null)) {
                throw ValidationException::withMessages(['subject_name' => "{$code} is a new subject. Enter its descriptive title."]);
            }
        }

        if (empty($class['section_id'])) {
            $class['section_id'] = $this->sectionIdFor($class['section_name']);
        }

        return $class;
    }

    /**
     * Save a new class on each of its days, or on none if any day conflicts.
     *
     * @param  array<string, mixed>  $class  validated, with academic_term_id
     * @return array<string, mixed> the class's own columns
     */
    public function create(array $class): array
    {
        $this->rejectConflicts($class);

        return DB::transaction(function () use ($class): array {
            $details = $this->withRecords($class);

            foreach ($class['days'] as $day) {
                ClassSession::create([...$details, 'day' => $day, 'academic_term_id' => $class['academic_term_id']]);
            }

            return $details;
        });
    }

    /**
     * Save changes to one class, which stays on one day.
     *
     * @param  array<string, mixed>  $class  validated, with academic_term_id
     */
    public function update(ClassSession $schedule, array $class): void
    {
        if (count($class['days']) > 1) {
            throw ValidationException::withMessages(['days' => 'Choose one day when editing. Use Copy to add the class on another day.']);
        }

        $this->rejectConflicts($class, $schedule->id);

        DB::transaction(function () use ($class, $schedule): void {
            $schedule->update([...$this->withRecords($class), 'day' => $class['days'][0]]);
        });
    }

    /**
     * Conflicts of a class being filled in, shown while the form is open.
     * Works on a partly filled form; saving checks everything again.
     *
     * @return array<string, mixed> the answer sent to the form
     */
    public function check(Request $request, int $termId, ?ClassSession $edited = null): array
    {
        $request->validate([
            'days' => ['nullable', 'array'],
            'days.*' => [Rule::in(array_keys(ClassSession::DAY_NAMES))],
            'start_time' => ['nullable', 'string'],
            'end_time' => ['nullable', 'string'],
            'section_name' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $start = (string) $request->input('start_time');
        $end = (string) $request->input('end_time');
        $isTime = fn (string $time): bool => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) === 1;

        if (! $isTime($start) || ! $isTime($end)) {
            return ['conflicts' => (object) [], 'complete' => false];
        }

        if ($end <= $start) {
            return ['conflicts' => ['end_time' => ['The class must end after it starts.']], 'complete' => false];
        }

        $class = [
            'academic_term_id' => $edited->academic_term_id ?? $termId,
            'room_id' => $request->integer('room_id'),
            'faculty_id' => $request->integer('faculty_id'),
            'section_id' => $this->sectionIdFor((string) $request->input('section_name')),
            'days' => array_values(array_unique($request->input('days') ?? [])),
            'start_time' => $start.':00',
            'end_time' => $end.':00',
            'status' => $request->input('status') ?? 'active',
        ];

        $conflicts = $this->conflicts($class, $edited?->id);

        $answer = [
            'conflicts' => (object) $conflicts,
            'complete' => $class['days'] !== [] && $class['room_id'] > 0
                && $request->filled('faculty_id') && $request->filled('section_name'),
        ];

        if (isset($conflicts['room_id'])) {
            $answer['free_rooms'] = app(ScheduleConflicts::class)
                ->freeRooms($class, $class['days'], $edited?->id)
                ->map(fn (Room $room): array => [
                    'id' => $room->id,
                    'label' => $room->room_name.($room->floor?->building ? ' · '.$room->floor->building->building_name : ''),
                ]);
        }

        return $answer;
    }

    public function sectionIdFor(string $name): ?int
    {
        return Section::query()
            ->whereRaw('LOWER(section_name) = ?', [mb_strtolower(trim($name))])
            ->value('id');
    }

    /**
     * @param  array<string, mixed>  $class
     */
    private function rejectConflicts(array $class, ?int $ignoreId = null): void
    {
        $conflicts = $this->conflicts($class, $ignoreId);

        if ($conflicts !== []) {
            throw ValidationException::withMessages($conflicts);
        }
    }

    /**
     * Conflicts on any of the class's days, by field. A room, faculty member
     * or section that is new or not chosen yet can't be in another class.
     *
     * @param  array<string, mixed>  $class
     * @return array<string, list<string>>
     */
    private function conflicts(array $class, ?int $ignoreId = null): array
    {
        $messages = [];

        foreach ($class['days'] as $day) {
            $found = app(ScheduleConflicts::class)->find([
                ...$class,
                'day' => $day,
                'room_id' => (int) $class['room_id'],
                'faculty_id' => (int) $class['faculty_id'],
                'section_id' => (int) $class['section_id'],
            ], $ignoreId);

            foreach ($found as $field => $message) {
                $messages[$field][] = count($class['days']) > 1 ? ClassSession::DAY_NAMES[$day].': '.$message : $message;
            }
        }

        return $messages;
    }

    /**
     * The class's own columns, after creating its new subject or section.
     *
     * @param  array<string, mixed>  $class
     * @return array<string, mixed>
     */
    private function withRecords(array $class): array
    {
        $subjectId = $class['subject_id'] ?? Subject::create([
            'subject_code' => $class['subject_code'],
            'subject_name' => trim($class['subject_name']),
        ])->id;

        $sectionId = $class['section_id'] ?? Section::create(['section_name' => trim($class['section_name'])])->id;

        return [
            'room_id' => (int) $class['room_id'],
            'faculty_id' => (int) $class['faculty_id'],
            'subject_id' => (int) $subjectId,
            'section_id' => (int) $sectionId,
            'start_time' => $class['start_time'],
            'end_time' => $class['end_time'],
            'status' => $class['status'],
            'description' => $class['description'] ?? null,
        ];
    }
}
