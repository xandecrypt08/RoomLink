@extends('layouts.app')

@section('title', "Cancel Today's Classes")

@section('content')

<div class="page-header">

    <div>

        <span class="page-eyebrow">CLASSROOM SESSIONS</span>

        <h1>Cancel Today's Classes</h1>

        <p>
            Every class below is marked as not held for {{ now()->format('l, M j') }}, with the reason you give.
            A class in progress is ended, and the rooms are released for other classes.
        </p>

    </div>

    <div class="page-header-actions">
        <a href="{{ route('faculty.dashboard') }}" class="btn btn-secondary">
            ← Back to Dashboard
        </a>
    </div>

</div>


@if ($errors->any())
    <div class="alert alert-error">
        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif


<div class="content-card">

    <div class="table-toolbar">
        <div>
            <h2>Classes to cancel</h2>
            <span class="table-count">{{ $classes->count() }} {{ Str::plural('class', $classes->count()) }} today</span>
        </div>
    </div>

    <div class="table-responsive">

        <table class="roomlink-table">

            <thead>
                <tr>
                    <th>Time</th>
                    <th>Subject</th>
                    <th>Section</th>
                    <th>Room</th>
                </tr>
            </thead>

            <tbody>
                @foreach($classes as $class)
                    <tr>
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

        </table>

    </div>

</div>


<div class="content-card form-card">

    <form action="{{ route('faculty.cancel-today.store') }}" method="POST">
        @csrf

        <div class="form-grid">

            <div class="form-group form-group-full">
                <label for="reason">
                    Reason <span class="required">*</span>
                </label>

                <textarea
                    name="reason"
                    id="reason"
                    rows="3"
                    maxlength="500"
                    required
                    placeholder="e.g. On sick leave today; on official travel for a seminar."
                >{{ old('reason') }}</textarea>

                <span class="form-help">The same reason is recorded for every class.</span>
            </div>

        </div>

        <div class="form-actions">
            <a href="{{ route('faculty.dashboard') }}" class="btn btn-secondary">
                Keep my classes
            </a>

            <button type="submit" class="btn btn-delete" onclick="return confirm('Cancel all {{ $classes->count() }} of today\'s classes?');">
                Cancel {{ $classes->count() === 1 ? 'Today\'s Class' : 'All '.$classes->count().' Classes' }}
            </button>
        </div>

    </form>

</div>

@endsection
