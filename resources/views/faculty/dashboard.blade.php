@extends('layouts.app')

@section('title', 'Faculty Dashboard')

@section('content')

<div class="page-header">

    <div>
        <span class="page-eyebrow">FACULTY PORTAL</span>

        <h1>Welcome back, {{ $faculty->first_name }}</h1>

        <p>
            Your classes and classroom sessions for {{ now()->format('l, F j') }}.
        </p>
    </div>

    <div class="page-header-actions">
        <a href="{{ route('faculty.schedule.import.create') }}" class="btn btn-secondary">
            Upload Teaching Load
        </a>

        <a href="{{ route('faculty.rooms.index') }}" class="btn btn-secondary">
            Find a Room
        </a>

        <a href="{{ route('faculty.temporary-requests.index') }}" class="btn btn-primary">
            Room Requests
        </a>
    </div>

</div>

@if(session('success'))
    <div class="alert alert-success">
        {{ session('success') }}
    </div>
@endif

@if(session('error'))
    <div class="alert alert-error">
        {{ session('error') }}
    </div>
@endif

@if($facultyRecord === null)
    <div class="alert alert-warning">
        You have no classes in RoomLink yet. <a href="{{ route('faculty.schedule.import.create') }}">Upload your teaching load</a> to add them.
    </div>
@endif


{{-- Today at a glance (same stat cards as the admin dashboard) --}}

<div class="dashboard-stats">

    <div class="dashboard-stat-card">
        <div class="stat-icon campus-icon"><x-icon name="calendar" /></div>
        <div class="stat-content">
            <span>Classes Today</span>
            <strong>{{ $todaySchedules->count() }}</strong>
            <small>Scheduled for {{ now()->format('l') }}</small>
        </div>
    </div>

    <div class="dashboard-stat-card">
        <div class="stat-icon stat-icon-available"><x-icon name="check-circle" /></div>
        <div class="stat-content">
            <span>Held Today</span>
            <strong>{{ $heldTodayCount }}</strong>
            <small>Classes started today</small>
        </div>
    </div>

    <div class="dashboard-stat-card">
        <div class="stat-icon room-icon"><x-icon name="door" /></div>
        <div class="stat-content">
            <span>Current Room</span>
            <strong>{{ $activeSession?->room->room_name ?? '—' }}</strong>
            <small>{{ $activeSession ? 'Session in progress' : 'No active session' }}</small>
        </div>
    </div>

    <div class="dashboard-stat-card">
        <div class="stat-icon building-icon"><x-icon name="inbox" /></div>
        <div class="stat-content">
            <span>Room Requests</span>
            <strong>{{ $pendingRequestCount }}</strong>
            <small>Waiting for your decision</small>
        </div>
    </div>

</div>


{{-- Approved room requests: start the session from here (RLNK-27). --}}
@foreach($approvedRequests as $approvedRequest)
    <div class="alert alert-success approved-request-alert">
        <span>Your request to use <strong>{{ $approvedRequest->room->room_name }}</strong> was approved.</span>
        @include('faculty.temporary-requests.partials.start-session', ['temporaryRequestId' => $approvedRequest->id])
    </div>
@endforeach

{{-- Active Session (RLNK-21/22) --}}

@if($activeSession)

    <div class="dashboard-panel active-session-card">

        <div class="panel-header">

            <div>
                <span class="panel-eyebrow">ACTIVE SESSION</span>

                <h2>{{ $activeSession->room->room_name }}</h2>

                <p class="panel-subtitle">
                    {{ $activeSession->room->floor?->building?->building_name }}
                    · Floor {{ $activeSession->room->floor?->floor_number }}
                </p>
            </div>

            <span class="room-status status-occupied">
                In Session
            </span>

        </div>

        <div class="session-facts">

            @if($activeSession->classSession)
                <div>
                    <span>Class</span>
                    <strong>
                        {{ $activeSession->classSession->subject->subject_code }}
                        · {{ $activeSession->classSession->section->section_name }}
                    </strong>
                </div>
            @else
                <div>
                    <span>Class</span>
                    <strong>Temporary session</strong>
                </div>
            @endif

            <div>
                <span>Started</span>
                <strong>
                    {{ $activeSession->started_at->format('g:i A') }}
                    ({{ $activeSession->started_at->diffForHumans(null, true) }} ago)
                </strong>
            </div>

        </div>

        <form
            action="{{ route('faculty.sessions.end', $activeSession) }}"
            method="POST"
            class="panel-actions"
            onsubmit="return confirm('End your session in {{ addslashes($activeSession->room->room_name) }}? The room will be released for other classes.');"
        >
            @csrf

            <a href="{{ route('faculty.transfer.create') }}" class="btn btn-secondary">
                Transfer Class
            </a>

            <button type="submit" class="btn btn-delete">
                End Session
            </button>
        </form>

    </div>

@endif


{{-- Current & Next Class --}}

<div class="dashboard-grid">

    <div class="dashboard-panel">

        <span class="panel-eyebrow">CURRENT CLASS</span>

        @if($currentClass)

            <h2 class="panel-title">
                {{ $currentClass->subject->subject_code }}
            </h2>

            <p class="panel-subtitle">{{ $currentClass->subject->subject_name }}</p>

            <div class="session-facts">
                <div>
                    <span>Room</span>
                    <strong>{{ $currentClass->room->room_name }}</strong>
                </div>
                <div>
                    <span>Section</span>
                    <strong>{{ $currentClass->section->section_name }}</strong>
                </div>
                <div>
                    <span>Time</span>
                    <strong>
                        {{ $currentClass->start_time->format('g:i A') }}
                        – {{ $currentClass->end_time->format('g:i A') }}
                    </strong>
                </div>
            </div>

            @if(! $activeSession && $todaysSessionStatuses->get($currentClass->id)?->contains('not_started'))
                <div class="alert alert-warning verify-message">
                    This class was marked as not started and its room was released. You can still start it while the room is free.
                </div>
            @endif

            @if(! $activeSession)
                <div class="scan-hint">
                    <span class="scan-hint-icon" aria-hidden="true"><x-icon name="scan" /></span>
                    <span>
                        To start this class, scan the QR code posted in
                        <strong>{{ $currentClass->room->room_name }}</strong>.
                        <a href="{{ route('faculty.rooms.index') }}">Can't scan it?</a>
                    </span>
                </div>

                <div class="panel-actions">
                    @include('faculty.partials.qr-scanner')
                </div>
            @endif

        @else

            <h2 class="panel-title">No class right now</h2>

            <p class="panel-subtitle">You have no class scheduled at this time.</p>

        @endif

    </div>


    <div class="dashboard-panel">

        <span class="panel-eyebrow">NEXT CLASS</span>

        @if($nextClass)

            <h2 class="panel-title">
                {{ $nextClass->subject->subject_code }}
            </h2>

            <p class="panel-subtitle">{{ $nextClass->subject->subject_name }}</p>

            <div class="session-facts">
                <div>
                    <span>Room</span>
                    <strong>{{ $nextClass->room->room_name }}</strong>
                </div>
                <div>
                    <span>Section</span>
                    <strong>{{ $nextClass->section->section_name }}</strong>
                </div>
                <div>
                    <span>Time</span>
                    <strong>
                        {{ $nextClass->start_time->format('g:i A') }}
                        – {{ $nextClass->end_time->format('g:i A') }}
                    </strong>
                </div>
            </div>

        @else

            <h2 class="panel-title">No more classes</h2>

            <p class="panel-subtitle">You have no more classes scheduled today.</p>

        @endif

    </div>

</div>


{{-- Today's Schedule --}}

<div class="content-card">

    <div class="table-toolbar">
        <div>
            <h2>Today's Schedule</h2>
            <span class="table-count">
                {{ $todaySchedules->count() }} class{{ $todaySchedules->count() != 1 ? 'es' : '' }} on {{ now()->format('l') }}
            </span>
        </div>

        <div class="page-header-actions">
            @if($facultyRecord)
                <a href="{{ route('faculty.cancel-ahead.index') }}" class="btn btn-secondary">
                    Cancel Classes Ahead
                </a>
            @endif

            {{-- Cancel the whole day, while at least one class hasn't been held or marked. --}}
            @if($todaySchedules->contains(fn ($schedule) => $todaysSessionStatuses->get($schedule->id, collect())->every(fn ($status) => $status === 'active')))
                <a href="{{ route('faculty.cancel-today.create') }}" class="btn btn-delete">
                    Cancel Today's Classes
                </a>
            @endif
        </div>
    </div>

    @if($todaySchedules->isEmpty())

        <div class="empty-state">
            <div class="empty-state-icon"><x-icon name="calendar" /></div>
            <h3>No classes today</h3>
            <p>Enjoy the free day. Classes scheduled for today will appear here.</p>
        </div>

    @else

        <div class="table-responsive">

            <table class="roomlink-table">

                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Subject</th>
                        <th>Section</th>
                        <th>Room</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>

                <tbody>

                    @foreach($todaySchedules as $schedule)

                        @php
                            $sessionStatuses = $todaysSessionStatuses->get($schedule->id, collect());
                            $isRunning = $activeSession && (int) $activeSession->class_session_id === (int) $schedule->id;
                            $canMarkNotHeld = ! $sessionStatuses->contains('not_held')
                                && $sessionStatuses->every(fn ($status) => $status === 'active');
                        @endphp

                        <tr>

                            <td class="nowrap">
                                <div class="table-primary">{{ $schedule->start_time->format('g:i A') }}</div>
                                <div class="table-secondary">until {{ $schedule->end_time->format('g:i A') }}</div>
                            </td>

                            <td>
                                <div class="table-primary">{{ $schedule->subject->subject_code }}</div>
                                <div class="table-secondary">{{ $schedule->subject->subject_name }}</div>
                            </td>

                            <td>{{ $schedule->section->section_name }}</td>

                            <td>{{ $schedule->room->room_name }}</td>

                            <td>
                                @if($sessionStatuses->contains('not_held'))
                                    <span class="room-status status-maintenance">Not Held</span>
                                @elseif($isRunning)
                                    <span class="room-status status-occupied">In Session</span>
                                @elseif($sessionStatuses->contains('not_started'))
                                    <span class="room-status status-maintenance">Not Started</span>
                                @elseif($sessionStatuses->isNotEmpty())
                                    <span class="room-status status-available">Held</span>
                                @elseif($currentClass && $currentClass->id === $schedule->id)
                                    <span class="room-status status-occupied">Now</span>
                                @elseif($schedule->start_time->format('H:i:s') > now()->format('H:i:s'))
                                    <span class="room-status status-neutral">Upcoming</span>
                                @else
                                    <span class="room-status status-neutral">Ended</span>
                                @endif
                            </td>

                            <td class="table-actions-cell">
                                @if($canMarkNotHeld)
                                    <a href="{{ route('faculty.not-held.create', $schedule) }}" class="action-delete table-action">
                                        Mark Not Held
                                    </a>
                                @endif
                            </td>

                        </tr>

                    @endforeach

                </tbody>

            </table>

        </div>

    @endif

</div>

@endsection
