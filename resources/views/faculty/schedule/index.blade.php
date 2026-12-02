@extends('layouts.app')

@section('title', 'My Schedule')

@section('content')

<div data-record-page data-session-page data-check-url="{{ route('faculty.classes.check') }}">
<div class="page-header">

    <div>

        <span class="page-eyebrow">OVERVIEW</span>

        <h1>My Schedule</h1>

        <p>
            Your classes for the week. Upload your teaching load, or add and edit classes one by one; RoomLink checks that the room and section are free.
        </p>

    </div>

    <div class="page-header-actions">
        <x-term-picker />

        <a href="{{ route('faculty.cancel-ahead.index') }}" class="btn btn-secondary">
            Cancel Classes Ahead
        </a>

        <a href="{{ route('faculty.schedule.import.create') }}" class="btn btn-secondary">
            Upload My Teaching Load
        </a>

        @if($canEdit)
            <button type="button" class="btn btn-primary" data-open="session" data-title="Add a Class">+ Add a Class</button>
        @endif
    </div>

</div>


<x-term-notice />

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


<div class="content-card">

    @if($classesByDay->isEmpty())

        <div class="small-empty-state">
            <strong>No classes in {{ \App\Support\SelectedTerm::get()->label }} yet</strong>
            <span>Upload your teaching load (PDF, Excel, Word, or a photo of your class list), or add your classes one by one with + Add a Class.</span>
        </div>

    @else

        <div class="timetable-card wide-only">
            <x-timetable :classes="$classes" hide="faculty" />
        </div>

        <div class="table-toolbar">
            <div>
                <h2>Weekly Classes</h2>
                <span class="table-count">
                    {{ $classesByDay->flatten()->count() }}
                    {{ \Illuminate\Support\Str::plural('class', $classesByDay->flatten()->count()) }}
                </span>
            </div>
        </div>

        <div class="table-responsive">

            <table class="roomlink-table">

                <thead>
                    <tr>
                        <th>Day</th>
                        <th>Time</th>
                        <th>Subject</th>
                        <th>Section</th>
                        <th>Room</th>
                        @if($canEdit)
                            <th>Actions</th>
                        @endif
                    </tr>
                </thead>

                <tbody>

                    @foreach($classesByDay as $day => $classes)

                        @foreach($classes as $class)

                            <tr>

                                <td class="nowrap">
                                    @if($loop->first)
                                        <div class="table-primary">{{ $dayNames[$day] ?? $day }}</div>
                                    @endif
                                </td>

                                <td class="nowrap">
                                    {{ $class->start_time?->format('g:i A') }} – {{ $class->end_time?->format('g:i A') }}
                                </td>

                                <td>
                                    <div class="table-primary">{{ $class->subject->subject_code ?? '—' }}</div>
                                    <div class="table-secondary">{{ $class->subject->subject_name ?? '' }}</div>
                                </td>

                                <td>{{ $class->section->section_name ?? '—' }}</td>

                                <td>
                                    <div class="table-primary">{{ $class->room->room_name ?? '—' }}</div>
                                    <div class="table-secondary">{{ $class->room->floor->building->building_name ?? '' }}</div>
                                </td>
                                @if($canEdit)
                                    @php($values = [
                                        'room_id' => $class->room_id,
                                        'subject_code' => $class->subject?->subject_code,
                                        'section_name' => $class->section?->section_name,
                                        'start_time' => $class->start_time?->format('H:i'),
                                        'end_time' => $class->end_time?->format('H:i'),
                                        'description' => $class->description,
                                    ])
                                    <td>
                                        <div class="table-actions">
                                            <button type="button" class="action-edit" data-open="session" data-title="Edit Class" data-record="{{ $class->id }}" data-values="{{ json_encode([...$values, 'days' => [$class->day]]) }}">Edit</button>

                                            <button type="button" class="action-view" data-open="session" data-title="Copy Class" data-values="{{ json_encode($values) }}" title="Add the same class on another day or for another section">Copy</button>

                                            <form method="POST" action="{{ route('faculty.classes.destroy', $class) }}" onsubmit="return confirm('Remove {{ $class->subject?->subject_code }} on {{ $class->day_name }} from your schedule?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="action-delete">Remove</button>
                                            </form>
                                        </div>
                                    </td>
                                @endif
                            </tr>

                        @endforeach

                    @endforeach

                </tbody>

            </table>

        </div>

    @endif

</div>

@if($canEdit)
    @include('admin.schedules.partials.class-dialog', [
        'storeUrl' => route('faculty.classes.store'),
        'updateUrl' => route('faculty.classes.update', '__ID__'),
        'faculties' => null,
    ])

    @if($errors->any())
        <script type="application/json" data-old-input>@json(session()->getOldInput())</script>
    @elseif(session('repeat'))
        <script type="application/json" data-repeat>@json(session('repeat'))</script>
    @endif
@endif

</div>

@endsection

@push('scripts')
@if($canEdit)
    <script src="{{ \App\Support\Asset::url('js/class-sessions.js') }}"></script>
    <script src="{{ \App\Support\Asset::url('js/record-dialogs.js') }}"></script>
@endif
@endpush
