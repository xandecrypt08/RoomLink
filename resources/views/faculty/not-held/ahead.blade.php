@extends('layouts.app')

@section('title', 'Cancel Classes Ahead')

@section('content')

<div class="page-header">

    <div>

        <span class="page-eyebrow">CLASSROOM SESSIONS</span>

        <h1>Cancel Classes Ahead</h1>

        <p>
            Cancel classes on later days, for example for a planned leave. Each one is marked as not held for its day,
            and its room is free for other classes. You can restore a class until its day comes.
        </p>

    </div>

    <div class="page-header-actions">
        <a href="{{ route('faculty.dashboard') }}" class="btn btn-secondary">
            ← Back to Dashboard
        </a>
    </div>

</div>


@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif

@if(session('error'))
    <div class="alert alert-error">{{ session('error') }}</div>
@endif

@if ($errors->any())
    <div class="alert alert-error">
        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif


{{-- 1. Which days --}}
<form method="GET" action="{{ route('faculty.cancel-ahead.index') }}" class="content-card report-filters">

    <label>From
        <input type="date" name="from" value="{{ $from?->toDateString() ?? $tomorrow->toDateString() }}" min="{{ $tomorrow->toDateString() }}" required>
    </label>

    <label>To
        <input type="date" name="to" value="{{ $to?->toDateString() ?? $tomorrow->toDateString() }}" min="{{ $tomorrow->toDateString() }}">
    </label>

    <button type="submit" class="btn btn-primary">Show my classes</button>

    <span class="form-help">Up to {{ $maxDays }} days at a time. For today, use Cancel Today's Classes on your dashboard.</span>

</form>


{{-- 2. Which classes, and why --}}
@if($from !== null)

    <div class="content-card">

        <div class="table-toolbar">
            <div>
                <h2>Your classes</h2>
                <span class="table-count">
                    {{ $from->format('D, M j') }}@if(! $from->isSameDay($to)) – {{ $to->format('D, M j') }}@endif
                </span>
            </div>
        </div>

        @if($days->isEmpty())

            <div class="small-empty-state">
                <strong>No classes on these days</strong>
                <span>Choose other days to see their classes.</span>
            </div>

        @else

            <form method="POST" action="{{ route('faculty.cancel-ahead.store') }}">
                @csrf
                <input type="hidden" name="from" value="{{ $from->toDateString() }}">
                <input type="hidden" name="to" value="{{ $to->toDateString() }}">

                <div class="table-responsive">

                    <table class="roomlink-table">

                        <thead>
                            <tr>
                                <th class="import-check-cell">Cancel</th>
                                <th>Time</th>
                                <th>Subject</th>
                                <th>Section</th>
                                <th>Room</th>
                            </tr>
                        </thead>

                        @foreach($days as $day)
                            <tbody>
                                <tr class="import-term-heading">
                                    <th colspan="5" scope="rowgroup">{{ $day['date']->format('l, F j') }}</th>
                                </tr>

                                @foreach($day['classes'] as ['class' => $class, 'cancelled' => $isCancelled])
                                    <tr>
                                        <td class="import-check-cell">
                                            @if($isCancelled)
                                                <span class="room-status status-maintenance">Cancelled</span>
                                            @else
                                                <input
                                                    type="checkbox"
                                                    name="classes[]"
                                                    value="{{ $class->id }}|{{ $day['date']->toDateString() }}"
                                                    aria-label="Cancel {{ $class->subject->subject_code }} on {{ $day['date']->format('l, M j') }}"
                                                    checked
                                                >
                                            @endif
                                        </td>
                                        <td class="nowrap">
                                            <div class="table-primary">{{ $class->start_time->format('g:i A') }}</div>
                                            <div class="table-secondary">until {{ $class->end_time->format('g:i A') }}</div>
                                        </td>
                                        <td>
                                            <div class="table-primary">{{ $class->subject->subject_code }}</div>
                                            <div class="table-secondary">{{ $class->subject->subject_name }}</div>
                                        </td>
                                        <td>{{ $class->section->section_name }}</td>
                                        <td>{{ $class->room->room_name }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        @endforeach

                    </table>

                </div>

                @if($days->flatMap(fn ($day) => $day['classes'])->contains('cancelled', false))

                    <div class="import-footer">

                        <div class="form-group form-group-full">
                            <label for="reason">Reason <span class="required">*</span></label>
                            <textarea
                                name="reason"
                                id="reason"
                                rows="3"
                                maxlength="500"
                                required
                                placeholder="e.g. On approved leave; attending a seminar in Manila."
                            >{{ old('reason') }}</textarea>
                            <span class="form-help">The same reason is recorded for every ticked class.</span>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-delete" onclick="return confirm('Cancel the ticked classes?');">
                                Cancel Ticked Classes
                            </button>
                        </div>

                    </div>

                @endif

            </form>

        @endif

    </div>

@endif


{{-- Already cancelled for later days --}}
<div class="content-card">

    <div class="table-toolbar">
        <div>
            <h2>Upcoming cancellations</h2>
            <span class="table-count">{{ $upcoming->count() }} {{ Str::plural('class', $upcoming->count()) }} cancelled ahead</span>
        </div>
    </div>

    @if($upcoming->isEmpty())

        <div class="small-empty-state">
            <strong>None yet</strong>
            <span>Classes you cancel ahead of time appear here until their day.</span>
        </div>

    @else

        <div class="table-responsive">

            <table class="roomlink-table">

                <thead>
                    <tr>
                        <th>Day</th>
                        <th>Subject</th>
                        <th>Section</th>
                        <th>Room</th>
                        <th>Reason</th>
                        <th></th>
                    </tr>
                </thead>

                <tbody>
                    @foreach($upcoming as $cancellation)
                        <tr>
                            <td class="nowrap">
                                <div class="table-primary">{{ $cancellation->started_at->format('D, M j') }}</div>
                                <div class="table-secondary">{{ $cancellation->started_at->format('g:i A') }}</div>
                            </td>
                            <td>
                                <div class="table-primary">{{ $cancellation->classSession?->subject?->subject_code }}</div>
                                <div class="table-secondary">{{ $cancellation->classSession?->subject?->subject_name }}</div>
                            </td>
                            <td>{{ $cancellation->classSession?->section?->section_name }}</td>
                            <td>{{ $cancellation->room?->room_name }}</td>
                            <td>{{ $cancellation->reason }}</td>
                            <td class="table-actions-cell">
                                <form method="POST" action="{{ route('faculty.cancel-ahead.destroy', $cancellation) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="action-view">Restore</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>

            </table>

        </div>

    @endif

</div>

@endsection
