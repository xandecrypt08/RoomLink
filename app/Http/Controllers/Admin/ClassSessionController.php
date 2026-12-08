<?php

namespace App\Http\Controllers\Admin;

use App\Actions\CopyTermClasses;
use App\Http\Controllers\Controller;
use App\Models\AcademicTerm;
use App\Models\ClassSession;
use App\Models\Faculty;
use App\Models\Program;
use App\Models\Room;
use App\Models\Section;
use App\Models\Subject;
use App\Rules\InAdminsCollege;
use App\Support\ClassSessionForm;
use App\Support\SelectedTerm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Class Sessions on one page, with its sections and the teaching-load import.
 *
 * One form saves a class on several days at once. The subject and section are
 * typed in and created when new. Faculty members are added on the Faculty
 * page, which also makes their login account.
 */
class ClassSessionController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('admin.schedules.index', [
            'schedules' => ClassSession::visibleTo($user)->with(['room.floor.building', 'faculty', 'subject', 'section'])
                ->inTerm(SelectedTerm::get())
                ->orderedByWeek()
                ->get(),
            'term' => SelectedTerm::get(),
            'copySources' => AcademicTerm::whereKeyNot(SelectedTerm::get()->id)
                ->whereHas('classSessions', fn ($query) => $query->where('status', 'active'))
                ->orderByDesc('school_year')
                ->orderByDesc('semester')
                ->get(),
            'sections' => Section::visibleTo($user)->with('program.college')->withCount(['classSessions' => fn ($query) => $query->inTerm(SelectedTerm::get())])->orderBy('section_name')->get(),
            'sectionPrograms' => Program::visibleTo($user)->with('college')->inListOrder()->get(),
            'subjects' => Subject::visibleTo($user)->orderBy('subject_code')->get(['id', 'subject_code', 'subject_name']),
            'faculties' => Faculty::visibleTo($user)->orderBy('last_name')->orderBy('first_name')->get(),
            'rooms' => Room::with('floor.building')->orderBy('room_name')->get(),
            'search' => $request->input('search'),
            // Links from other pages open a form straight away.
            'openForm' => match (true) {
                $request->boolean('add') => 'add',
                $request->boolean('load') => 'load',
                default => null,
            },
            'editId' => $request->integer('edit') ?: null,
            'roomId' => $request->integer('room_id') ?: null,
            'facultyId' => $request->integer('faculty_id') ?: null,
        ]);
    }

    /**
     * Classes are added in a pop-up on the Class Sessions page.
     */
    public function create(Request $request): RedirectResponse
    {
        return redirect()->route('schedules.index', ['add' => 1, ...$request->only('room_id')]);
    }

    /**
     * Save the class on every ticked day, or on none if any day has a conflict.
     */
    public function store(Request $request, ClassSessionForm $form): RedirectResponse
    {
        $term = SelectedTerm::fromForm($request);
        $class = [...$form->validated($request), 'academic_term_id' => $term->id];

        $this->rejectOtherColleges($request, $class);

        $saved = $form->create($class);

        SelectedTerm::set($term);

        $count = count($class['days']);
        $redirect = redirect()
            ->route('schedules.index')
            ->with('success', $count === 1 ? 'Class session created successfully.' : "{$count} class sessions created successfully.");

        // Keep the details that usually stay the same for the next class.
        if ($request->boolean('another')) {
            $redirect->with('repeat', [
                '_dialog' => 'session',
                'faculty_id' => $saved['faculty_id'],
                'section_name' => Section::find($saved['section_id'])->section_name,
                'subject_code' => Subject::find($saved['subject_id'])->subject_code,
                'room_id' => $saved['room_id'],
            ]);
        }

        return $redirect;
    }

    /**
     * Copy another semester's classes into the one being viewed.
     */
    public function copy(Request $request, CopyTermClasses $copyTermClasses): RedirectResponse
    {
        $to = SelectedTerm::fromForm($request);

        $validated = $request->validate([
            'from_term_id' => ['required', 'exists:academic_terms,id', Rule::notIn([$to->id])],
            'faculty_id' => ['nullable', 'exists:faculties,id', new InAdminsCollege(Faculty::class, $request->user())],
        ], [
            'from_term_id.required' => 'Choose the semester to copy from.',
            'from_term_id.not_in' => 'Choose a different semester to copy from.',
        ]);

        $result = $copyTermClasses->handle(
            AcademicTerm::findOrFail($validated['from_term_id']),
            $to,
            isset($validated['faculty_id']) ? Faculty::find($validated['faculty_id']) : null,
            $request->user()->isCollegeAdmin() ? $request->user()->college_id : null,
        );

        SelectedTerm::set($to);

        return redirect()
            ->route('schedules.index')
            ->with('success', $result['copied'].' '.Str::plural('class', $result['copied'])." copied to {$to->label}.")
            ->with('skipped', $result['skipped']);
    }

    /**
     * Conflicts of the class being filled in, shown while the form is open.
     * Works on a partly filled form; saving checks everything again.
     */
    public function check(Request $request, ClassSessionForm $form): JsonResponse
    {
        return response()->json($form->check($request, SelectedTerm::fromForm($request)->id, ClassSession::find($request->integer('_record'))));
    }

    /**
     * Classes are edited in a pop-up on the Class Sessions page.
     */
    public function edit(ClassSession $schedule): RedirectResponse
    {
        // The page lists one term, so show the class's own.
        if ($schedule->academicTerm !== null) {
            SelectedTerm::set($schedule->academicTerm);
        }

        return redirect()->route('schedules.index', ['edit' => $schedule->id]);
    }

    public function update(Request $request, ClassSession $schedule, ClassSessionForm $form): RedirectResponse
    {
        $class = [...$form->validated($request), 'academic_term_id' => $schedule->academic_term_id];

        $this->rejectOtherColleges($request, $class);

        $form->update($schedule, $class);

        return redirect()
            ->route('schedules.index')
            ->with('success', 'Class session updated successfully.');
    }

    /**
     * A College Administrator's class is taught by their college's faculty or
     * held for one of their college's sections.
     *
     * @param  array<string, mixed>  $class
     */
    private function rejectOtherColleges(Request $request, array $class): void
    {
        $user = $request->user();

        if (! $user->isCollegeAdmin()) {
            return;
        }

        $ownFaculty = Faculty::visibleTo($user)->whereKey($class['faculty_id'])->exists();
        $ownSection = filled($class['section_id'] ?? null) && Section::visibleTo($user)->whereKey($class['section_id'])->exists();

        if (! $ownFaculty && ! $ownSection) {
            throw ValidationException::withMessages([
                'faculty_id' => 'Choose a faculty member of your college, or a section of one of your programs.',
            ]);
        }
    }

    public function destroy(ClassSession $schedule): RedirectResponse
    {
        // Keep held classes linked to their schedule in the session log.
        if ($schedule->roomSessions()->exists()) {
            return redirect()
                ->route('schedules.index')
                ->with('error', 'This class session cannot be deleted because it has session history. Set its status to Inactive instead.');
        }

        $schedule->delete();

        return redirect()
            ->route('schedules.index')
            ->with('success', 'Class session deleted successfully.');
    }
}
