<?php

namespace App\Actions;

use App\Exceptions\ClassNotHeldException;
use App\Models\ClassSession;
use App\Models\Faculty;
use App\Models\RoomSession;
use Illuminate\Database\Eloquent\Collection;

/**
 * A faculty member cancels all of today's classes at once, for one reason:
 * each is marked not held as "Mark Not Held" does, so a class in progress is
 * ended and its room released. Classes already held today stay as they are.
 */
class CancelClassesForToday
{
    public function __construct(private MarkClassNotHeld $markClassNotHeld) {}

    /**
     * Today's classes of this faculty member, in order.
     *
     * @return Collection<int, ClassSession>
     */
    public function todaysClasses(Faculty $faculty): Collection
    {
        return ClassSession::with(['room.floor.building', 'subject', 'section', 'academicTerm'])
            ->where('faculty_id', $faculty->id)
            ->inCurrentTerm()
            ->where('day', ClassSession::dayCodeFor(now()))
            ->where('status', 'active')
            ->orderBy('start_time')
            ->get();
    }

    /**
     * Today's classes that can still be cancelled: not held and not already
     * marked. A class in progress can be.
     *
     * @return Collection<int, ClassSession>
     */
    public function cancellable(Faculty $faculty): Collection
    {
        $statuses = RoomSession::query()
            ->where('faculty_id', $faculty->id)
            ->whereNotNull('class_session_id')
            ->whereDate('started_at', now()->toDateString())
            ->get(['class_session_id', 'status'])
            ->groupBy('class_session_id');

        return $this->todaysClasses($faculty)->filter(function (ClassSession $class) use ($statuses): bool {
            $today = $statuses->get($class->id, collect())->pluck('status');

            return $today->every(fn (string $status) => $status === RoomSession::STATUS_ACTIVE);
        })->values();
    }

    /**
     * @return array{cancelled: list<string>, skipped: list<string>} subject codes
     */
    public function handle(Faculty $faculty, string $reason): array
    {
        $cancelled = [];
        $skipped = [];

        foreach ($this->cancellable($faculty) as $class) {
            try {
                $this->markClassNotHeld->handle($class, $reason);
                $cancelled[] = $class->subject->subject_code;
            } catch (ClassNotHeldException) {
                // Held or marked in the meantime.
                $skipped[] = $class->subject->subject_code;
            }
        }

        return ['cancelled' => $cancelled, 'skipped' => $skipped];
    }
}
