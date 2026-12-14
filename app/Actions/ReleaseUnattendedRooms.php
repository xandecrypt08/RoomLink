<?php

namespace App\Actions;

use App\Exceptions\TemporaryRequestDecisionException;
use App\Models\ClassSession;
use App\Models\Room;
use App\Models\RoomSession;
use App\Models\TemporaryClassroomRequest;
use App\Notifications\ClassNotStarted;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Logs classes nobody started within the grace period as not started, which
 * frees their rooms for the rest of the class time.
 */
class ReleaseUnattendedRooms
{
    public const REASON = 'No session started within the grace period.';

    /**
     * Note left on requests approved because the room was released.
     */
    public const REQUEST_NOTE = 'The class scheduled in this room was not started, so the room was released.';

    public function __construct(private ApproveTemporaryClassroomRequest $approveTemporaryClassroomRequest) {}

    /**
     * Only classes still going on are considered, so classes that passed
     * while the server was off are not logged as not started.
     *
     * @return int how many classes were logged as not started
     */
    public function handle(): int
    {
        $now = now();
        $released = 0;

        $ongoingClasses = ClassSession::query()
            ->inCurrentTerm()
            ->where('day', ClassSession::dayCodeFor($now))
            ->where('status', 'active')
            ->whereDoesntHave('roomSessions', fn ($sessions) => $sessions->onDay($now))
            ->get()
            ->filter(fn (ClassSession $class) => $class->isOngoingAt($now));

        foreach ($ongoingClasses as $class) {
            if ($this->graceEndsAt($class, $now)->isAfter($now)) {
                continue;
            }

            $session = $this->release($class, $now);

            if ($session !== null) {
                $session->faculty?->user?->notify(new ClassNotStarted($session));
                $released++;
            }
        }

        $this->approvePendingRequests($now);

        return $released;
    }

    /**
     * The grace period counts from the scheduled start. A class added or
     * changed after it started gets the whole grace period from then.
     */
    private function graceEndsAt(ClassSession $class, CarbonInterface $now): CarbonInterface
    {
        $startsAt = $class->startsOn($now);

        return $startsAt
            ->max($class->updated_at ?? $startsAt)
            ->copy()
            ->addMinutes(config('roomlink.start_grace_minutes'));
    }

    /**
     * Log the class as not started, unless it was started, cancelled or
     * logged in the meantime.
     */
    private function release(ClassSession $class, CarbonInterface $now): ?RoomSession
    {
        return DB::transaction(function () use ($class, $now): ?RoomSession {
            // Starting a session locks the room too, so the two can't overlap.
            Room::query()->lockForUpdate()->findOrFail($class->room_id);

            if ($class->roomSessions()->onDay($now)->exists()) {
                return null;
            }

            return $class->roomSessions()->create([
                'room_id' => $class->room_id,
                'faculty_id' => $class->faculty_id,
                'status' => RoomSession::STATUS_NOT_STARTED,
                'missed_start_at' => $class->startsOn($now),
                'reason' => self::REASON,
            ]);
        });
    }

    /**
     * Requests waiting for the absent faculty member's decision are approved,
     * the earliest first; the others for the same class are then turned down
     * as usual. Those for a room under maintenance wait until it is restored.
     */
    private function approvePendingRequests(CarbonInterface $now): void
    {
        TemporaryClassroomRequest::query()
            ->where('status', 'pending')
            ->where('created_at', '>=', $now->copy()->startOfDay())
            ->whereHas('scheduledClassSession', fn ($class) => $class->releasedOn($now))
            ->whereHas('room', fn ($room) => $room->where('status', '!=', 'maintenance'))
            ->oldest()
            ->oldest('id')
            ->get()
            ->each(function (TemporaryClassroomRequest $request): void {
                try {
                    $this->approveTemporaryClassroomRequest->handle($request, self::REQUEST_NOTE);
                } catch (TemporaryRequestDecisionException) {
                    // Expired, or turned down when an earlier request was approved.
                }
            });
    }
}
