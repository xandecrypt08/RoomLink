<?php

namespace App\Http\Controllers;

use App\Models\TemporaryClassroomRequest;
use App\Notifications\TemporaryClassroomRequestReviewed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Notifications of faculty members and administrators.
 */
class NotificationController extends Controller
{
    /**
     * Show the user's notifications, newest first.
     * Unread ones are highlighted on this visit, then marked as read.
     */
    public function index(Request $request): View
    {
        $notifications = $request->user()
            ->notifications()
            ->latest()
            ->paginate(20);

        $unreadIds = $notifications->getCollection()
            ->whereNull('read_at')
            ->pluck('id')
            ->all();

        $request->user()
            ->unreadNotifications()
            ->whereIn('id', $unreadIds)
            ->update(['read_at' => now()]);

        $startableRequestIds = $this->startableRequestIds($request, $notifications->getCollection());

        return view('notifications.index', compact('notifications', 'unreadIds', 'startableRequestIds'));
    }

    /**
     * The approved room requests among these notifications that the faculty
     * member can still start a session with. None while they are in a session.
     *
     * @param  Collection<int, DatabaseNotification>  $notifications
     * @return array<int, int>
     */
    private function startableRequestIds(Request $request, Collection $notifications): array
    {
        $faculty = $request->user()->faculty;

        if ($faculty === null || $faculty->roomSessions()->active()->exists()) {
            return [];
        }

        $requestIds = $notifications
            ->where('type', TemporaryClassroomRequestReviewed::class)
            ->where('data.status', 'approved')
            ->pluck('data.temporary_classroom_request_id')
            ->filter();

        if ($requestIds->isEmpty()) {
            return [];
        }

        return TemporaryClassroomRequest::query()
            ->with('scheduledClassSession')
            ->whereKey($requestIds)
            ->where('requester_id', $faculty->id)
            ->get()
            ->filter(fn (TemporaryClassroomRequest $approvedRequest) => $approvedRequest->canStartSessionAt(now()))
            ->modelKeys();
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return redirect()
            ->route($request->user()->isAdmin() ? 'admin.notifications.index' : 'faculty.notifications.index')
            ->with('success', 'All notifications marked as read.');
    }
}
