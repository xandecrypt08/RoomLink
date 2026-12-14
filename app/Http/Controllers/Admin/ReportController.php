<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Building;
use App\Models\Campus;
use App\Models\Room;
use App\Models\RoomIssue;
use App\Models\RoomMaintenance;
use App\Models\RoomSession;
use App\Support\Reports\CsvExport;
use App\Support\Reports\ReportFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Classroom utilization (RLNK-35) and room issue and maintenance reports
 * (RLNK-36), on screen and as CSV files that open in Excel.
 */
class ReportController extends Controller
{
    /**
     * What the utilization report can be narrowed to.
     */
    private const OUTCOMES = ['held' => 'Held', 'late' => 'Started late', 'not_started' => 'Not started'];

    public function utilization(Request $request): View|StreamedResponse
    {
        $filters = ReportFilters::fromRequest($request);

        $outcome = $request->query('outcome');
        $outcome = is_string($outcome) && array_key_exists($outcome, self::OUTCOMES) ? $outcome : null;

        $sessions = $this->inRooms(RoomSession::query(), $filters)
            ->loggedBetween($filters->from->startOfDay(), $filters->to->endOfDay())
            ->where('status', '!=', RoomSession::STATUS_NOT_HELD)
            ->when($outcome === 'not_started', fn ($query) => $query->where('status', RoomSession::STATUS_NOT_STARTED))
            ->when(in_array($outcome, ['held', 'late'], true), fn ($query) => $query->where('status', '!=', RoomSession::STATUS_NOT_STARTED))
            ->when($outcome === 'late', fn ($query) => $query->whereNotNull('missed_start_at'));

        if ($request->boolean('export')) {
            return CsvExport::download(
                "classroom-utilization-{$filters->period()}.csv",
                ['Campus', 'Building', 'Classroom', 'Faculty', 'Subject', 'Descriptive Title', 'Section', 'Started', 'Ended', 'Duration (minutes)', 'Status', 'Missed Start'],
                (clone $sessions)->with(self::SESSION_DETAILS)->orderByRaw('coalesce(started_at, missed_start_at)')->orderBy('id')->lazy()->map(fn (RoomSession $session): array => [
                    $session->room->floor?->building?->campus?->campus_name,
                    $session->room->floor?->building?->building_name,
                    $session->room->room_name,
                    $session->faculty->full_name,
                    $session->classSession?->subject?->subject_code ?? ($session->wasNotStarted() ? 'Deleted class' : 'Temporary session'),
                    $session->classSession?->subject?->subject_name,
                    $session->classSession?->section?->section_name,
                    $session->started_at?->format('Y-m-d H:i'),
                    $session->ended_at?->format('Y-m-d H:i') ?? ($session->isActive() ? 'In session' : null),
                    $session->durationMinutes(),
                    $session->wasNotStarted() ? 'Not started' : ($session->wasStartedLate() ? 'Started late' : 'Held'),
                    $session->missed_start_at?->format('Y-m-d H:i'),
                ]),
            );
        }

        // A class nobody started is in the log, but is not use of the room.
        $minutesByRoom = (clone $sessions)
            ->where('status', '!=', RoomSession::STATUS_NOT_STARTED)
            ->get(['id', 'room_id', 'status', 'started_at', 'ended_at'])
            ->groupBy('room_id')
            ->map(fn ($roomSessions) => ['sessions' => $roomSessions->count(), 'minutes' => $roomSessions->sum(fn (RoomSession $session) => $session->durationMinutes())])
            ->sortByDesc('minutes');

        return view('admin.reports.utilization', [
            ...$this->filterOptions($filters),
            'outcome' => $outcome,
            'outcomes' => self::OUTCOMES,
            'notStartedCount' => (clone $sessions)->where('status', RoomSession::STATUS_NOT_STARTED)->count(),
            'sessions' => $sessions->with(self::SESSION_DETAILS)->orderByRaw('coalesce(started_at, missed_start_at) desc')->paginate($this->rowsPerPage($request))->withQueryString(),
            'minutesByRoom' => $minutesByRoom,
            'roomsById' => Room::with('floor.building')->findMany($minutesByRoom->keys())->keyBy('id'),
        ]);
    }

    public function maintenance(Request $request): View|StreamedResponse
    {
        $filters = ReportFilters::fromRequest($request);
        $type = $request->input('type') === 'maintenance' ? 'maintenance' : 'issues';

        $records = $type === 'issues' ? $this->issues($filters) : $this->maintenances($filters);

        if ($request->boolean('export')) {
            return $type === 'issues' ? $this->exportIssues($records, $filters) : $this->exportMaintenances($records, $filters);
        }

        return view('admin.reports.maintenance', [
            ...$this->filterOptions($filters),
            'type' => $type,
            'records' => $records->paginate($this->rowsPerPage($request))->withQueryString(),
            'clearable' => $type === 'maintenance' ? $this->maintenances($filters)->whereNotNull('ended_at')->count() : 0,
        ]);
    }

    /**
     * Delete one finished maintenance record. A room still under maintenance
     * is restored from its page first.
     */
    public function destroyMaintenance(RoomMaintenance $maintenance): RedirectResponse
    {
        if ($maintenance->ended_at === null) {
            return back()->with('error', 'This room is still under maintenance. Restore it before deleting the record.');
        }

        $maintenance->delete();

        return back()->with('success', 'Maintenance record deleted.');
    }

    /**
     * Delete every finished maintenance record the filters show.
     */
    public function clearMaintenance(Request $request): RedirectResponse
    {
        $filters = ReportFilters::fromRequest($request);
        $ids = $this->maintenances($filters)->whereNotNull('ended_at')->pluck('id');

        RoomMaintenance::whereKey($ids)->delete();

        return back()->with('success', $ids->count().' '.Str::plural('maintenance record', $ids->count()).' deleted.');
    }

    private const SESSION_DETAILS = ['room.floor.building.campus', 'faculty', 'classSession.subject', 'classSession.section'];

    private function issues(ReportFilters $filters): Builder
    {
        return $this->inPeriod(RoomIssue::query(), $filters, 'created_at')
            ->with(['room.floor.building.campus', 'reporter'])
            ->when($filters->category, fn ($query) => $query->where('category', $filters->category))
            ->when($filters->status, fn ($query) => $query->where('status', $filters->status))
            ->latest('id');
    }

    /**
     * Maintenance periods that were going on at any time in the date range.
     */
    private function maintenances(ReportFilters $filters): Builder
    {
        return RoomMaintenance::visibleTo(auth()->user())
            ->with(['room.floor.building.campus', 'roomIssue', 'starter', 'ender'])
            ->where('started_at', '<=', $filters->to->endOfDay())
            ->where(fn ($query) => $query->whereNull('ended_at')->orWhere('ended_at', '>=', $filters->from->startOfDay()))
            ->whereHas('room', fn ($query) => $filters->applyToRooms($query))
            ->latest('started_at')
            ->latest('id');
    }

    private function exportIssues(Builder $issues, ReportFilters $filters): StreamedResponse
    {
        return CsvExport::download(
            "room-issues-{$filters->period()}.csv",
            ['Campus', 'Building', 'Classroom', 'Issue Category', 'Description', 'Reported By', 'Date Reported', 'Status', 'Assigned To', 'Resolution Date'],
            $issues->lazy()->map(fn (RoomIssue $issue): array => [
                $issue->room->floor?->building?->campus?->campus_name,
                $issue->room->floor?->building?->building_name,
                $issue->room->room_name,
                $issue->category_label,
                $issue->description,
                $issue->reporter->full_name,
                $issue->created_at->format('Y-m-d H:i'),
                $issue->status_label,
                $issue->assigned_to,
                $issue->resolved_at?->format('Y-m-d H:i'),
            ]),
        );
    }

    private function exportMaintenances(Builder $maintenances, ReportFilters $filters): StreamedResponse
    {
        return CsvExport::download(
            "room-maintenance-{$filters->period()}.csv",
            ['Campus', 'Building', 'Classroom', 'Reason', 'Issue Category', 'Status', 'Started', 'Started By', 'Restored', 'Restored By'],
            $maintenances->lazy()->map(fn (RoomMaintenance $maintenance): array => [
                $maintenance->room->floor?->building?->campus?->campus_name,
                $maintenance->room->floor?->building?->building_name,
                $maintenance->room->room_name,
                $maintenance->reason,
                $maintenance->roomIssue?->category_label,
                $maintenance->ended_at ? 'Restored' : 'Under maintenance',
                $maintenance->started_at->format('Y-m-d H:i'),
                $maintenance->starter?->full_name,
                $maintenance->ended_at?->format('Y-m-d H:i'),
                $maintenance->ender?->full_name,
            ]),
        );
    }

    /**
     * A printed report has every row; on screen it is paged.
     */
    private function rowsPerPage(Request $request): int
    {
        return $request->boolean('print') ? 10000 : 20;
    }

    private function inPeriod(Builder $query, ReportFilters $filters, string $column): Builder
    {
        return $this->inRooms($query, $filters)
            ->whereBetween($column, [$filters->from->startOfDay(), $filters->to->endOfDay()]);
    }

    private function inRooms(Builder $query, ReportFilters $filters): Builder
    {
        // A College Administrator reports on their college's sessions and rooms.
        return $query
            ->visibleTo(auth()->user())
            ->whereHas('room', fn ($rooms) => $filters->applyToRooms($rooms));
    }

    /**
     * @return array<string, mixed>
     */
    private function filterOptions(ReportFilters $filters): array
    {
        return [
            'filters' => $filters,
            'campuses' => Campus::orderBy('campus_name')->get(),
            'buildings' => Building::orderBy('building_name')->get(),
            'rooms' => Room::with('floor.building')->orderBy('room_name')->get(),
        ];
    }
}
