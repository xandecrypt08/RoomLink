<?php

namespace App\Http\Controllers\Faculty;

use App\Actions\EndForgottenSessions;
use App\Actions\EndRoomSession;
use App\Actions\MarkClassNotHeld;
use App\Actions\StartRoomSession;
use App\Exceptions\RoomUnavailableException;
use App\Http\Controllers\Controller;
use App\Models\ClassSession;
use App\Models\Faculty;
use App\Models\RetiredQrCode;
use App\Models\Room;
use App\Models\RoomSession;
use App\Models\TemporaryClassroomRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Lets faculty members start a classroom session by scanning the room's QR
 * code (RLNK-21) and end it to release the room (RLNK-22).
 */
class ClassroomSessionController extends Controller
{
    /**
     * How many minutes before the scheduled start a class may be started.
     */
    public const EARLY_START_MINUTES = 15;

    /**
     * Show the room, the verification result and the Start Session button.
     * This is the page the room's QR code opens.
     */
    public function scan(Request $request, string $code): View
    {
        $room = Room::with('floor.building.campus')
            ->where('qr_code', $code)
            ->first();

        $faculty = $request->user()->faculty;

        $schedule = null;
        $blocker = null;
        $approvedRequest = null;
        $lostClass = null;

        if ($room === null) {
            $retiredQrCode = RetiredQrCode::with('room')->where('qr_code', $code)->first();

            $blocker = $retiredQrCode?->replacedMessage()
                ?? 'This QR code does not belong to any RoomLink classroom. Report the damaged QR code to the administrator.';
        } else {
            [$schedule, $blocker, $approvedRequest, $lostClass] = $this->verify($room, $faculty);
        }

        return view('faculty.sessions.scan', compact(
            'room',
            'code',
            'schedule',
            'blocker',
            'approvedRequest',
            'lostClass'
        ));
    }

    /**
     * Start the session after the faculty member confirms it.
     */
    public function store(Request $request, StartRoomSession $startRoomSession): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:100'],
        ]);

        $room = Room::query()->where('qr_code', $validated['code'])->first();

        // The code was replaced or never existed; the scan page explains which.
        if ($room === null) {
            return redirect()->route('faculty.sessions.scan', $validated['code']);
        }

        $faculty = $request->user()->faculty;

        // Check again: the room or the time may have changed since the scan.
        [$schedule, $blocker] = $this->verify($room, $faculty);

        if ($blocker !== null) {
            return redirect()
                ->route('faculty.sessions.scan', $room->qr_code)
                ->with('error', $blocker);
        }

        try {
            $startRoomSession->handle($room, $faculty, $schedule);
        } catch (RoomUnavailableException $exception) {
            return redirect()
                ->route('faculty.sessions.scan', $room->qr_code)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('faculty.dashboard')
            ->with('success', "Session started in {$room->room_name} at ".now()->format('g:i A').'.');
    }

    /**
     * Manual start from Find a Room (RLNK-18), for when the room's QR code
     * cannot be scanned. Same checks as scanning, but the faculty member must
     * give a reason and the session is flagged for the administrator.
     * The room is addressed by ID so its QR code is never revealed.
     */
    public function manual(Request $request, Room $room): View
    {
        $room->load('floor.building.campus');

        [$schedule, $blocker, $approvedRequest, $lostClass] = $this->verify($room, $request->user()->faculty);

        return view('faculty.sessions.scan', [
            'room' => $room,
            'code' => null,
            'schedule' => $schedule,
            'blocker' => $blocker,
            'approvedRequest' => $approvedRequest,
            'lostClass' => $lostClass,
            'manual' => true,
        ]);
    }

    /**
     * Start a manual session after the faculty member gives their reason.
     */
    public function storeManual(Request $request, Room $room, StartRoomSession $startRoomSession): RedirectResponse
    {
        $validated = $request->validate([
            'manual_start_reason' => ['required', 'string', 'max:255'],
        ]);

        $faculty = $request->user()->faculty;

        [$schedule, $blocker] = $this->verify($room, $faculty);

        if ($blocker !== null) {
            return redirect()
                ->route('faculty.rooms.start', $room)
                ->with('error', $blocker);
        }

        try {
            $startRoomSession->handle(
                $room,
                $faculty,
                $schedule,
                RoomSession::STARTED_VIA_MANUAL,
                $validated['manual_start_reason'],
            );
        } catch (RoomUnavailableException $exception) {
            return redirect()
                ->route('faculty.rooms.start', $room)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('faculty.dashboard')
            ->with('success', "Session started in {$room->room_name} at ".now()->format('g:i A').'. It was started without scanning, so the administrator can see your reason.');
    }

    /**
     * Start a session from an approved room request (the Start Session button
     * in the approval notification), without scanning the room. Same checks
     * as scanning the room.
     */
    public function storeFromRequest(Request $request, TemporaryClassroomRequest $temporaryClassroomRequest, StartRoomSession $startRoomSession): RedirectResponse
    {
        $faculty = $request->user()->faculty;

        if ($faculty === null || $temporaryClassroomRequest->requester_id !== $faculty->id) {
            abort(403);
        }

        $room = $temporaryClassroomRequest->room;

        if (! $temporaryClassroomRequest->canStartSessionAt(now())) {
            return back()->with('error', "Your request for {$room->room_name} can no longer be used to start a session.");
        }

        [$schedule, $blocker] = $this->verify($room, $faculty);

        if ($blocker !== null) {
            return back()->with('error', $blocker);
        }

        try {
            $startRoomSession->handle($room, $faculty, $schedule, RoomSession::STARTED_VIA_REQUEST);
        } catch (RoomUnavailableException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('faculty.dashboard')
            ->with('success', "Session started in {$room->room_name} at ".now()->format('g:i A').'.');
    }

    /**
     * End the faculty member's active session and release the room.
     */
    public function end(Request $request, RoomSession $roomSession, EndRoomSession $endRoomSession): RedirectResponse
    {
        $faculty = $request->user()->faculty;

        if ($faculty === null || $roomSession->faculty_id !== $faculty->id) {
            abort(403);
        }

        $roomName = $roomSession->room->room_name;

        if (! $roomSession->isActive()) {
            return redirect()
                ->route('faculty.dashboard')
                ->with('error', "Your session in {$roomName} has already ended.");
        }

        $endRoomSession->handle($roomSession);

        return redirect()
            ->route('faculty.dashboard')
            ->with('success', 'Session ended at '.now()->format('g:i A').". {$roomName} is now available.");
    }

    /**
     * Check that the faculty member may start a session in the room right now.
     *
     * A faculty member with an approved temporary classroom request (RLNK-27)
     * may start a session in the requested room while the request is valid.
     * The session is linked to the class they named in the request, if any.
     *
     * Returns the class to link, the reason the session cannot start (null if
     * it can), the approved request being used (if any), and the faculty
     * member's own class if someone took the room after it was released.
     *
     * @return array{0: ?ClassSession, 1: ?string, 2: ?TemporaryClassroomRequest, 3: ?ClassSession}
     */
    private function verify(Room $room, ?Faculty $faculty): array
    {
        if ($faculty === null) {
            return [null, 'Your account is not linked to a faculty record yet. Please contact the administrator.', null, null];
        }

        // A session someone forgot to end must not block this one.
        app(EndForgottenSessions::class)->handleAtMostOnceAMinute();
        $room->refresh();

        if ($room->isUnderMaintenance()) {
            return [null, "{$room->room_name} is under maintenance and cannot be used right now.", null, null];
        }

        $roomSession = $room->activeSession()->with('faculty')->first();

        if ($roomSession !== null) {
            if ($roomSession->faculty_id === $faculty->id) {
                return [null, "You already have an active session in {$room->room_name}.", null, null];
            }

            $lostClass = $room->releasedClassSessionAt(now());

            if ($lostClass?->faculty_id === $faculty->id) {
                return [null, "{$room->room_name} was released because {$lostClass->subject->subject_code} was not started in time, and {$roomSession->faculty->full_name} is now using it. Request another room for your class.", null, $lostClass];
            }

            return [null, "{$room->room_name} is currently occupied by {$roomSession->faculty->full_name}.", null, null];
        }

        $ownActiveSession = $faculty->roomSessions()->active()->with('room')->first();

        if ($ownActiveSession !== null) {
            return [null, "You still have an active session in {$ownActiveSession->room->room_name}. End it before starting a new one.", null, null];
        }

        $schedule = $this->scheduledClassFor($room, $faculty);

        if ($schedule === null || $schedule->faculty_id !== $faculty->id) {
            $approvedRequest = $this->approvedRequestFor($room, $faculty, $schedule);

            if ($approvedRequest !== null) {
                $requesterClass = $approvedRequest->requesterClassSession;

                if ($requesterClass !== null && MarkClassNotHeld::isMarkedToday($requesterClass)) {
                    $requesterClass = null;
                }

                return [$requesterClass, null, $approvedRequest, null];
            }
        }

        if ($schedule === null) {
            return [null, "There is no class scheduled in {$room->room_name} right now. Classes can be started up to ".self::EARLY_START_MINUTES.' minutes before their scheduled time. To use it anyway, submit a temporary classroom request.', null, null];
        }

        if ($schedule->faculty_id !== $faculty->id) {
            return [null, "{$room->room_name} is scheduled for {$schedule->faculty->full_name} ({$schedule->subject->subject_code}) right now. Submit a temporary classroom request to use this room.", null, null];
        }

        if (MarkClassNotHeld::isMarkedToday($schedule)) {
            return [null, "You marked {$schedule->subject->subject_code} as not held today, so it can't be started.", null, null];
        }

        return [$schedule, null, null, null];
    }

    /**
     * The faculty member's approved request for this room that covers the
     * current time slot: made today, against the class now in the room (or
     * against no class when the room is free), and not yet expired. A request
     * against a class that was not started in time also counts.
     */
    private function approvedRequestFor(Room $room, Faculty $faculty, ?ClassSession $schedule): ?TemporaryClassroomRequest
    {
        $releasedClass = $room->releasedClassSessionAt(now());

        return $faculty->temporaryClassroomRequests()
            ->with([
                'scheduledClassSession',
                'scheduledFaculty',
                'requesterClassSession.subject',
                'requesterClassSession.section',
                'requesterClassSession.faculty',
            ])
            ->where('room_id', $room->id)
            ->where('status', 'approved')
            ->where(fn ($requests) => $requests
                ->where('scheduled_class_session_id', $schedule?->id)
                ->when($releasedClass, fn ($requests) => $requests->orWhere('scheduled_class_session_id', $releasedClass->id)))
            ->where('created_at', '>=', now()->startOfDay())
            ->latest()
            ->get()
            ->first(fn (TemporaryClassroomRequest $approvedRequest) => ! $approvedRequest->isExpiredAt(now()));
    }

    /**
     * The class scheduled in the room now, or starting within the early-start
     * window. A class not started in time no longer holds the room, but its
     * own faculty member may still start it late.
     */
    private function scheduledClassFor(Room $room, Faculty $faculty): ?ClassSession
    {
        $now = now();
        $currentTime = $now->format('H:i:s');
        $earliestStart = $now->copy()->addMinutes(self::EARLY_START_MINUTES)->format('H:i:s');

        return $room->classSessions()
            ->with(['faculty', 'subject', 'section'])
            ->inCurrentTerm()
            ->where('day', $this->dayCode($now->format('D')))
            ->where('status', 'active')
            ->where(fn ($classes) => $classes
                ->where('faculty_id', $faculty->id)
                ->orWhere(fn ($others) => $others->notReleasedOn($now)))
            ->orderBy('start_time')
            ->get()
            ->first(fn (ClassSession $schedule) => $schedule->start_time->format('H:i:s') <= $earliestStart
                && $schedule->end_time->format('H:i:s') > $currentTime);
    }

    /**
     * Convert a day name (Mon, Tue, ...) to the code stored in class_sessions.day.
     */
    private function dayCode(string $dayName): string
    {
        return [
            'Mon' => 'M',
            'Tue' => 'T',
            'Wed' => 'W',
            'Thu' => 'Th',
            'Fri' => 'F',
            'Sat' => 'S',
            'Sun' => 'Su',
        ][$dayName];
    }
}
