<?php

namespace App\Http\Controllers\Faculty;

use App\Actions\MarkClassNotHeld;
use App\Exceptions\ClassNotHeldException;
use App\Http\Controllers\Controller;
use App\Models\ClassSession;
use App\Models\Faculty;
use App\Models\RoomSession;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * A faculty member cancels classes on later days ahead of time (for example
 * a planned leave): choose the days, tick the classes, give one reason. Each
 * is marked not held for its day, so its room is free and it won't be
 * started. Upcoming cancellations can be restored until their day.
 */
class CancelAheadController extends Controller
{
    /**
     * How many days a cancellation can be made at once.
     */
    private const MAX_DAYS = 31;

    public function index(Request $request): View
    {
        $faculty = $this->faculty($request);
        $tomorrow = CarbonImmutable::tomorrow();

        $validated = $request->validate([
            'from' => ['nullable', 'date', 'after_or_equal:'.$tomorrow->toDateString()],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ], [
            'from.after_or_equal' => 'Choose a day from tomorrow on. To cancel today\'s classes, use Cancel Today\'s Classes.',
            'to.after_or_equal' => 'The last day can\'t be before the first.',
        ]);

        $from = isset($validated['from']) ? CarbonImmutable::parse($validated['from']) : null;
        $to = $from === null ? null : CarbonImmutable::parse($validated['to'] ?? $validated['from']);

        if ($from !== null && $from->diffInDays($to) >= self::MAX_DAYS) {
            $to = $from->addDays(self::MAX_DAYS - 1);
        }

        return view('faculty.not-held.ahead', [
            'from' => $from,
            'to' => $to,
            'tomorrow' => $tomorrow,
            'days' => $from === null ? collect() : $this->classesByDay($faculty, $from, $to),
            'upcoming' => $this->upcomingCancellations($faculty),
            'maxDays' => self::MAX_DAYS,
        ]);
    }

    public function store(Request $request, MarkClassNotHeld $markClassNotHeld): RedirectResponse
    {
        $faculty = $this->faculty($request);

        $validated = $request->validate([
            'classes' => ['required', 'array', 'min:1'],
            'classes.*' => ['string', 'regex:/^\d+\|\d{4}-\d{2}-\d{2}$/'],
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'classes.required' => 'Tick at least one class to cancel.',
        ]);

        $cancelled = 0;
        $problems = [];

        foreach ($validated['classes'] as $choice) {
            [$id, $date] = explode('|', $choice);
            $class = ClassSession::with(['subject', 'academicTerm'])->where('faculty_id', $faculty->id)->find($id);
            $day = CarbonImmutable::parse($date);

            if ($class === null || $day->lessThanOrEqualTo(CarbonImmutable::today())) {
                continue;
            }

            try {
                $markClassNotHeld->handle($class, $validated['reason'], $day);
                $cancelled++;
            } catch (ClassNotHeldException $exception) {
                $problems[] = $exception->getMessage();
            }
        }

        $redirect = redirect()->route('faculty.cancel-ahead.index', $request->only('from', 'to'));

        if ($cancelled === 0) {
            return $redirect->with('error', $problems[0] ?? 'Nothing was cancelled.');
        }

        return $redirect->with('success', "{$cancelled} ".($cancelled === 1 ? 'class is' : 'classes are').' cancelled ahead of time. Their rooms will be free for other classes on those days.'
            .($problems !== [] ? ' '.implode(' ', $problems) : ''));
    }

    /**
     * Restore a class cancelled ahead of time, before its day comes.
     */
    public function destroy(Request $request, RoomSession $roomSession): RedirectResponse
    {
        abort_if($roomSession->faculty_id !== $this->faculty($request)->id || $roomSession->status !== RoomSession::STATUS_NOT_HELD, 403);

        if (! $roomSession->started_at->isAfter(CarbonImmutable::today()->endOfDay())) {
            return back()->with('error', 'A class can only be restored before its day.');
        }

        $roomSession->loadMissing('classSession.subject');
        $roomSession->delete();

        return back()->with('success', ($roomSession->classSession?->subject?->subject_code ?? 'The class').' on '.$roomSession->started_at->format('l, M j').' is restored.');
    }

    /**
     * Each day in the range that has classes, with each class and whether it
     * is already cancelled.
     *
     * @return Collection<string, array{date: CarbonImmutable, classes: Collection<int, array{class: ClassSession, cancelled: bool}>}>
     */
    private function classesByDay(Faculty $faculty, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $classes = ClassSession::with(['room', 'subject', 'section'])
            ->where('faculty_id', $faculty->id)
            ->inCurrentTerm()
            ->where('status', 'active')
            ->orderBy('start_time')
            ->get();

        $cancelled = RoomSession::query()
            ->where('faculty_id', $faculty->id)
            ->where('status', RoomSession::STATUS_NOT_HELD)
            ->whereBetween('started_at', [$from->startOfDay(), $to->endOfDay()])
            ->get(['class_session_id', 'started_at'])
            ->map(fn (RoomSession $session) => $session->class_session_id.'|'.$session->started_at->toDateString())
            ->flip();

        return collect(CarbonPeriod::create($from, $to))
            ->map(fn ($date) => CarbonImmutable::parse($date))
            ->mapWithKeys(fn (CarbonImmutable $date) => [$date->toDateString() => [
                'date' => $date,
                'classes' => $classes->where('day', ClassSession::dayCodeFor($date))->values()
                    ->map(fn (ClassSession $class) => [
                        'class' => $class,
                        'cancelled' => $cancelled->has($class->id.'|'.$date->toDateString()),
                    ]),
            ]])
            ->filter(fn (array $day) => $day['classes']->isNotEmpty());
    }

    /**
     * Classes this faculty member has cancelled for later days.
     *
     * @return Collection<int, RoomSession>
     */
    private function upcomingCancellations(Faculty $faculty): Collection
    {
        return RoomSession::with(['classSession.subject', 'classSession.section', 'room'])
            ->where('faculty_id', $faculty->id)
            ->where('status', RoomSession::STATUS_NOT_HELD)
            ->where('started_at', '>', CarbonImmutable::today()->endOfDay())
            ->orderBy('started_at')
            ->get();
    }

    private function faculty(Request $request): Faculty
    {
        $faculty = $request->user()->faculty;

        abort_if($faculty === null, 403);

        return $faculty;
    }
}
