<?php

namespace App\Http\Controllers;

use App\Models\RoomSession;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FacultyLocatorController extends Controller
{
    /**
     * Show where faculty members are teaching right now. Only sessions that
     * are still running are listed, so a location disappears once it ends.
     * A student sees only the faculty teaching one of their sections.
     */
    public function index(Request $request): View
    {
        $now = now();

        $sectionIds = $request->user()->isStudent() ? $request->user()->sections()->pluck('sections.id') : null;

        $locatedSessions = RoomSession::query()
            ->active()
            ->when($sectionIds !== null, fn ($query) => $query->whereHas('classSession', fn ($class) => $class->whereIn('section_id', $sectionIds)))
            ->where('started_at', '>=', $now->copy()->startOfDay())
            ->with([
                'faculty',
                'room.floor.building.campus',
                'classSession.subject',
                'classSession.section',
            ])
            ->get()
            ->filter(fn (RoomSession $session) => $session->isLocatableAt($now))
            ->sortBy(fn (RoomSession $session) => $session->faculty->last_name.' '.$session->faculty->first_name)
            ->values();

        return view('locator.index', [
            'locatedSessions' => $locatedSessions,
            'forStudent' => $sectionIds !== null,
            'hasNoSections' => $sectionIds !== null && $sectionIds->isEmpty(),
        ]);
    }
}
