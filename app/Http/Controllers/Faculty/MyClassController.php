<?php

namespace App\Http\Controllers\Faculty;

use App\Http\Controllers\Controller;
use App\Models\ClassSession;
use App\Models\Faculty;
use App\Support\ClassSessionForm;
use App\Support\SelectedTerm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Faculty add and edit their own classes on My Schedule, with the same form
 * and conflict checks administrators use on Class Sessions. Every class is
 * theirs: the faculty member can't be changed, and only their own classes
 * can be edited or removed.
 */
class MyClassController extends Controller
{
    public function store(Request $request, ClassSessionForm $form): RedirectResponse
    {
        $this->asTheirOwn($request);

        $term = SelectedTerm::fromForm($request);
        $class = $form->create([...$form->validated($request), 'academic_term_id' => $term->id]);

        SelectedTerm::set($term);

        $count = count($request->input('days', []));

        $redirect = redirect()
            ->route('faculty.schedule.index')
            ->with('success', $count === 1 ? 'Class added to your schedule.' : "{$count} classes added to your schedule.");

        // Keep the details that usually stay the same for the next class.
        if ($request->boolean('another')) {
            $redirect->with('repeat', [
                '_dialog' => 'session',
                'section_name' => $request->input('section_name'),
                'subject_code' => $request->input('subject_code'),
                'room_id' => $class['room_id'],
            ]);
        }

        return $redirect;
    }

    public function update(Request $request, ClassSession $classSession, ClassSessionForm $form): RedirectResponse
    {
        $this->ownClass($request, $classSession);
        $this->asTheirOwn($request);

        $form->update($classSession, [...$form->validated($request), 'academic_term_id' => $classSession->academic_term_id]);

        return redirect()
            ->route('faculty.schedule.index')
            ->with('success', 'Class updated.');
    }

    /**
     * Take a class off the schedule. One that was already held stays in the
     * session history, set to inactive, rather than being deleted.
     */
    public function destroy(Request $request, ClassSession $classSession): RedirectResponse
    {
        $this->ownClass($request, $classSession);

        $classSession->loadMissing('subject');

        if ($classSession->roomSessions()->exists()) {
            $classSession->update(['status' => 'inactive']);
        } else {
            $classSession->delete();
        }

        return redirect()
            ->route('faculty.schedule.index')
            ->with('success', "{$classSession->subject->subject_code} on {$classSession->day_name} is removed from your schedule.");
    }

    /**
     * Conflicts while the form is being filled in.
     */
    public function check(Request $request, ClassSessionForm $form): JsonResponse
    {
        $this->asTheirOwn($request);

        $edited = ClassSession::where('faculty_id', $this->faculty($request)->id)->find($request->integer('_record'));

        return response()->json($form->check($request, SelectedTerm::fromForm($request)->id, $edited));
    }

    /**
     * The class is always the signed-in faculty member's, and active.
     */
    private function asTheirOwn(Request $request): void
    {
        $request->merge(['faculty_id' => $this->faculty($request)->id, 'status' => 'active']);
    }

    private function ownClass(Request $request, ClassSession $classSession): void
    {
        abort_if($classSession->faculty_id !== $this->faculty($request)->id, 403);
    }

    private function faculty(Request $request): Faculty
    {
        $faculty = $request->user()->faculty;

        abort_if($faculty === null, 403);

        return $faculty;
    }
}
