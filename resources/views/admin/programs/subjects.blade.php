@extends('layouts.admin')

@section('title', 'Edit '.$program->program_code.' Subjects')

@section('content')

@php
    $mode = 'edit';
    // Quoted text ("lV") in a font where l, I and 1 look different.
    $explain = fn (string $message): string => preg_replace('/“(.*?)”/u', '“<code class="import-char">$1</code>”', e($message));
@endphp

<div class="page-header">

    <div>
        <span class="page-eyebrow">ACADEMIC DATA</span>
        <h1>Edit {{ $program->program_code }} Subjects</h1>
        <p>
            {{ $program->program_name }}, by year and semester as in its prospectus. Change any code, title or heading,
            add subjects, or untick one to take it out of {{ $program->program_code }}. Nothing is saved until you click Save.
        </p>
    </div>

    <div class="page-header-actions">
        <a href="{{ route('curriculum.index', ['program' => $program->id]) }}" class="btn btn-secondary">
            ← Back to Curriculum
        </a>
    </div>

</div>


@if($errors->any())
    <div class="alert alert-error">
        @foreach(array_unique($errors->all()) as $message)
            <div>{{ $message }}</div>
        @endforeach
    </div>
@endif

@if($notes !== [])
    <div class="alert alert-warning import-checks" data-import-checks data-phrase="may need a look">
        <strong data-checks-count>{{ count($notes) }} {{ Str::plural('row', count($notes)) }} may need a look.</strong>
        Click one to go to it.
        <ul>
            @foreach($notes as $index => $rowNotes)
                <li data-check-link="{{ $index }}">
                    <a href="#import-row-{{ $index }}">{{ $rows[$index]['code'] ?: 'Row '.($index + 1) }}</a>:
                    {!! $explain($rowNotes[0]['message']) !!}@if(count($rowNotes) > 1) (and {{ count($rowNotes) - 1 }} more)@endif
                </li>
            @endforeach
        </ul>
    </div>
@endif


<form method="POST" action="{{ route('programs.subjects.update', $program) }}">

    @csrf
    @method('PUT')

    <div class="content-card">

        <div class="table-toolbar">

            <div>
                <h2>Subjects</h2>
                <span class="table-count">
                    {{ $rows->count() }} {{ Str::plural('subject', $rows->count()) }} in
                    <span class="program-tag">{{ $program->program_code }}</span>
                    · a subject shared with another program changes there too
                </span>
            </div>

            <label class="import-select-all">
                <input type="checkbox" data-select-all {{ $rows->every(fn ($row) => $row['import'] ?? true) ? 'checked' : '' }}>
                Keep all
            </label>

        </div>

        <div class="table-responsive" data-subject-table data-next-index="{{ $rows->isEmpty() ? 0 : $rows->keys()->max() + 1 }}">

            @include('admin.subjects.partials.subject-table')

        </div>

        <div class="import-footer">

            <button type="button" class="btn btn-secondary" data-add-group>+ Year &amp; semester</button>

            <div class="form-actions">
                <a href="{{ route('curriculum.index', ['program' => $program->id]) }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Save Subjects</button>
            </div>

        </div>

    </div>

</form>

{{-- Copied by the page for a new subject or a new year and semester. --}}
<template data-new-row>
    @include('admin.subjects.partials.subject-row', ['index' => '__INDEX__', 'row' => ['code' => '', 'title' => '', 'import' => true, 'year_level' => null, 'semester' => null], 'notes' => []])
</template>

<template data-new-group>
    <table>
        @include('admin.subjects.partials.subject-group-open', ['groupYear' => null, 'groupSemester' => null, 'count' => 0])
        </tbody>
    </table>
</template>

@endsection


@push('scripts')
<script src="{{ \App\Support\Asset::url('js/subject-review.js') }}"></script>
@endpush
