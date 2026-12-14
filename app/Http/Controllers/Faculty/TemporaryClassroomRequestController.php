<?php

namespace App\Http\Controllers\Faculty;

use App\Actions\ReleaseUnattendedRooms;
use App\Http\Controllers\Controller;
use App\Models\ClassSession;
use App\Models\Faculty;
use App\Models\RetiredQrCode;
use App\Models\Room;
use App\Models\TemporaryClassroomRequest;
use App\Notifications\TemporaryClassroomRequested;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TemporaryClassroomRequestController extends Controller
{
    public function index(Request $request): View
    {
        $faculty = $this->currentFaculty($request);

        $myRequests = $faculty->temporaryClassroomRequests()
            ->with([
                'room.floor.building.campus',
                'scheduledFaculty',
                'scheduledClassSession',
                'requesterClassSession.subject',
            ])
            ->latest()
            ->get();

        $incomingRequests = $faculty->incomingTemporaryClassroomRequests()
            ->with([
                'room.floor.building.campus',
                'requester',
                'scheduledClassSession',
                'requesterClassSession.subject',
                'requesterClassSession.section',
            ])
            ->latest()
            ->get();

        /*
         * Highlight requests the faculty member has not seen yet,
         * then mark their notifications as read.
         */
        $unreadNotifications = $request->user()
            ->unreadNotifications()
            ->where('type', TemporaryClassroomRequested::class)
            ->get();

        $newRequestIds = $unreadNotifications
            ->pluck('data.temporary_classroom_request_id')
            ->all();

        $unreadNotifications->markAsRead();

        return view('faculty.temporary-requests.index', compact(
            'faculty',
            'myRequests',
            'incomingRequests',
            'newRequestIds'
        ));
    }

    public function create(Request $request): View
    {
        $faculty = $this->currentFaculty($request);

        $code = trim((string) $request->query('code', ''));

        // The faculty member's class that needs another room, if they came from it.
        $forClassId = $request->integer('class');

        $room = null;
        $scheduledSession = null;
        $releasedSession = null;
        $retiredQrCode = null;

        if ($code !== '') {
            $room = Room::with('floor.building.campus')
                ->where('qr_code', $code)
                ->first();

            $scheduledSession = $room?->scheduledClassSessionAt(now());
            $releasedSession = $scheduledSession === null ? $room?->releasedClassSessionAt(now()) : null;

            if ($room === null) {
                $retiredQrCode = RetiredQrCode::with('room')->where('qr_code', $code)->first();
            }
        }

        $mySessionsToday = $faculty->classSessions()
            ->with(['room', 'subject', 'section'])
            ->inCurrentTerm()
            ->where('day', ClassSession::dayCodeFor(now()))
            ->where('status', 'active')
            ->orderBy('start_time')
            ->get();

        return view('faculty.temporary-requests.create', compact(
            'faculty',
            'code',
            'forClassId',
            'room',
            'scheduledSession',
            'releasedSession',
            'mySessionsToday',
            'retiredQrCode'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $faculty = $this->currentFaculty($request);

        $validated = $request->validate([
            'room_id' => 'required|exists:rooms,id',
            'requester_class_session_id' => [
                'nullable',
                Rule::exists('class_sessions', 'id')
                    ->where('faculty_id', $faculty->id),
            ],
            'reason' => 'required|string|max:500',
        ]);

        $room = Room::findOrFail($validated['room_id']);

        if ($room->isUnderMaintenance()) {
            return back()
                ->withInput()
                ->withErrors([
                    'room_id' => 'This room is under maintenance and cannot be requested.',
                ]);
        }

        $scheduledSession = $room->scheduledClassSessionAt(now());

        $releasedSession = $scheduledSession === null ? $room->releasedClassSessionAt(now()) : null;

        if (($scheduledSession ?? $releasedSession)?->faculty_id === $faculty->id) {
            return back()
                ->withInput()
                ->withErrors([
                    'room_id' => 'You are already scheduled in this room right now.',
                ]);
        }

        $hasPendingRequest = $faculty->temporaryClassroomRequests()
            ->where('room_id', $room->id)
            ->where('status', 'pending')
            ->exists();

        if ($hasPendingRequest) {
            return back()
                ->withInput()
                ->withErrors([
                    'room_id' => 'You already have a pending request for this room.',
                ]);
        }

        $hasApprovedRequest = $faculty->temporaryClassroomRequests()
            ->with('scheduledClassSession')
            ->where('room_id', $room->id)
            ->where('status', 'approved')
            ->where('created_at', '>=', now()->startOfDay())
            ->get()
            ->contains(fn (TemporaryClassroomRequest $approvedRequest) => ! $approvedRequest->isExpiredAt(now()));

        if ($hasApprovedRequest) {
            return back()
                ->withInput()
                ->withErrors([
                    'room_id' => 'Your request for this room is already approved. Scan the room to start your session.',
                ]);
        }

        /*
         * With no class in the room there is nobody to ask, so the request
         * is approved at once. The approval only holds while the room stays
         * free: for a class nobody started in time, until that class ends.
         */
        $temporaryRequest = TemporaryClassroomRequest::create([
            'requester_id' => $faculty->id,
            'requester_class_session_id' => $validated['requester_class_session_id'] ?? null,
            'room_id' => $room->id,
            'scheduled_class_session_id' => ($scheduledSession ?? $releasedSession)?->id,
            'scheduled_faculty_id' => $scheduledSession?->faculty_id,
            'reason' => $validated['reason'],
            'status' => $scheduledSession ? 'pending' : 'approved',
            'decision_note' => $releasedSession ? ReleaseUnattendedRooms::REQUEST_NOTE : null,
            'decided_at' => $scheduledSession ? null : now(),
        ]);

        $scheduledSession?->faculty?->user?->notify(
            new TemporaryClassroomRequested($temporaryRequest)
        );

        return redirect()
            ->route('faculty.temporary-requests.index')
            ->with('success', match (true) {
                $scheduledSession !== null => 'Request submitted. The scheduled faculty has been notified.',
                $releasedSession !== null => 'The class scheduled in this room was not started, so your request was approved. You can start your session.',
                default => 'No class is scheduled in this room right now, so your request was approved. You can start your session.',
            });
    }

    /**
     * Get the Faculty record of the logged-in faculty member.
     */
    private function currentFaculty(Request $request): Faculty
    {
        $faculty = $request->user()->faculty;

        abort_unless(
            $faculty,
            403,
            'Your account is not linked to a faculty record.'
        );

        return $faculty;
    }
}
