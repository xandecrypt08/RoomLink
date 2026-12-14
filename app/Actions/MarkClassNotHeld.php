<?php

namespace App\Actions;

use App\Exceptions\ClassNotHeldException;
use App\Models\ClassSession;
use App\Models\RoomSession;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class MarkClassNotHeld
{
    public function __construct(private EndRoomSession $endRoomSession) {}

    /**
     * Record that today's occurrence of a scheduled class did not take place,
     * or, with a later $date, that it won't (cancelled ahead of time).
     *
     * If today's class was already started, its session is closed as not held
     * and the room is released. Otherwise a not-held entry is written to the
     * session log so reports show the missed class; on its day the class is
     * treated as marked that morning.
     *
     * @throws ClassNotHeldException when the class isn't on that day, or was already held or marked.
     */
    public function handle(ClassSession $schedule, string $reason, ?CarbonInterface $date = null): RoomSession
    {
        if ($date !== null && $date->copy()->startOfDay()->greaterThan(now()->startOfDay())) {
            return $this->ahead($schedule, $reason, $date->copy()->startOfDay());
        }

        $today = now();

        if ($schedule->day !== ClassSession::dayCodeFor($today) || $schedule->status !== 'active'
            || ! $schedule->academicTerm?->is_current) {
            throw ClassNotHeldException::notScheduledToday($schedule);
        }

        return DB::transaction(function () use ($schedule, $reason, $today): RoomSession {
            $todaysSessions = $schedule->roomSessions()
                ->onDay($today)
                ->lockForUpdate()
                ->get();

            if ($todaysSessions->contains('status', RoomSession::STATUS_NOT_HELD)) {
                throw ClassNotHeldException::alreadyMarked($schedule);
            }

            $activeSession = $todaysSessions->firstWhere('status', RoomSession::STATUS_ACTIVE);

            if ($activeSession !== null) {
                return $this->endRoomSession->handle($activeSession, RoomSession::STATUS_NOT_HELD, $reason);
            }

            if ($todaysSessions->contains('status', RoomSession::STATUS_NOT_STARTED)) {
                throw ClassNotHeldException::notStartedInTime($schedule);
            }

            if ($todaysSessions->isNotEmpty()) {
                throw ClassNotHeldException::alreadyHeld($schedule);
            }

            return $schedule->roomSessions()->create([
                'room_id' => $schedule->room_id,
                'faculty_id' => $schedule->faculty_id,
                'status' => RoomSession::STATUS_NOT_HELD,
                'started_at' => $today->copy()->setTimeFromTimeString($schedule->start_time->format('H:i:s')),
                'ended_at' => $today,
                'reason' => $reason,
            ]);
        });
    }

    /**
     * Cancel a later day's occurrence of the class. Nothing can have happened
     * on that day yet, so only a not-held entry for it is written.
     *
     * @throws ClassNotHeldException
     */
    private function ahead(ClassSession $schedule, string $reason, CarbonInterface $date): RoomSession
    {
        if ($schedule->day !== ClassSession::dayCodeFor($date) || $schedule->status !== 'active'
            || ! $schedule->academicTerm?->is_current) {
            throw ClassNotHeldException::notScheduledOn($schedule, $date);
        }

        return DB::transaction(function () use ($schedule, $reason, $date): RoomSession {
            if (self::isMarkedOn($schedule, $date)) {
                throw ClassNotHeldException::alreadyCancelled($schedule, $date);
            }

            $start = $date->copy()->setTimeFromTimeString($schedule->start_time->format('H:i:s'));

            return $schedule->roomSessions()->create([
                'room_id' => $schedule->room_id,
                'faculty_id' => $schedule->faculty_id,
                'status' => RoomSession::STATUS_NOT_HELD,
                'started_at' => $start,
                'ended_at' => $start,
                'reason' => $reason,
            ]);
        });
    }

    /**
     * Whether today's occurrence of the class has been marked not held.
     */
    public static function isMarkedToday(ClassSession $schedule): bool
    {
        return self::isMarkedOn($schedule, now());
    }

    /**
     * Whether the class's occurrence on that day has been marked not held.
     */
    public static function isMarkedOn(ClassSession $schedule, CarbonInterface $date): bool
    {
        return $schedule->roomSessions()
            ->where('status', RoomSession::STATUS_NOT_HELD)
            ->onDay($date)
            ->exists();
    }
}
