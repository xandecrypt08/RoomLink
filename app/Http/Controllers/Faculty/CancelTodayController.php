<?php

namespace App\Http\Controllers\Faculty;

use App\Actions\CancelClassesForToday;
use App\Http\Controllers\Controller;
use App\Models\Faculty;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A faculty member cancels all of today's classes at once, with one reason,
 * for example when on leave. Each class is marked not held and its room
 * released, as "Mark Not Held" does for one class.
 */
class CancelTodayController extends Controller
{
    public function create(Request $request, CancelClassesForToday $cancelClasses): View|RedirectResponse
    {
        $classes = $cancelClasses->cancellable($this->faculty($request));

        if ($classes->isEmpty()) {
            return redirect()->route('faculty.dashboard')->with('error', 'You have no classes left to cancel today.');
        }

        return view('faculty.not-held.today', ['classes' => $classes]);
    }

    public function store(Request $request, CancelClassesForToday $cancelClasses): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $result = $cancelClasses->handle($this->faculty($request), $validated['reason']);

        if ($result['cancelled'] === []) {
            return redirect()->route('faculty.dashboard')->with('error', 'You have no classes left to cancel today.');
        }

        $count = count($result['cancelled']);

        return redirect()
            ->route('faculty.dashboard')
            ->with('success', "Today's ".($count === 1 ? 'class' : "{$count} classes")
                .' ('.implode(', ', $result['cancelled']).') '.($count === 1 ? 'is' : 'are').' marked as not held, and the rooms are free for other classes.'
                .($result['skipped'] !== [] ? ' '.implode(', ', $result['skipped']).' had already been held.' : ''));
    }

    private function faculty(Request $request): Faculty
    {
        $faculty = $request->user()->faculty;

        abort_if($faculty === null, 403);

        return $faculty;
    }
}
