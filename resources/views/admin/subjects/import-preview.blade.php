@extends('layouts.admin')

@section('title', 'Review Subjects')

@section('content')

@php
    // Quoted readings ("lV", "{T-409") in a font where l, I and 1 look different.
    $explain = fn (string $message): string => preg_replace('/“(.*?)”/u', '“<code class="import-char">$1</code>”', e($message));
    $newCount = $rows->whereNull('existing')->count();
    $existingCount = $rows->count() - $newCount;
@endphp

<div class="page-header">

    <div>
        <span class="page-eyebrow">ACADEMIC DATA</span>
        <h1>Review Subjects</h1>
        <p>
            Found {{ $rows->count() }} subject{{ $rows->count() !== 1 ? 's' : '' }} in {{ $fileName }}{{ $pages > 1 ? " ({$pages} pages)" : '' }}.
            Check the codes, titles, year levels and semesters, untick anything that isn't a subject, then import.
        </p>
    </div>

    <div class="page-header-actions">
        <a href="{{ route('subjects.import.create') }}" class="btn btn-secondary">
            ← Upload a Different File
        </a>
    </div>

</div>


@if($errors->any())
    <div class="alert alert-error">
        {{ $errors->first() }}
    </div>
@endif

@if($usedOcr)
    <div class="alert alert-warning">
        Some of this document was read from pictures, so a letter or digit may be misread.
        Compare the codes and titles with the document before importing.
    </div>
@endif


@if($notes !== [])
    <div class="alert alert-warning import-checks" data-import-checks>
        <strong data-checks-count>{{ count($notes) }} {{ Str::plural('row', count($notes)) }} may have been read wrong.</strong>
        Everything else read cleanly. Click a row to go to it; each is highlighted with what to check.
        <ul>
            @foreach($notes as $index => $rowNotes)
                <li data-check-link="{{ $index }}">
                    <a href="#import-row-{{ $index }}">{{ $rows[$index]['code'] ?: 'Row '.($index + 1) }}</a>:
                    {!! $explain($rowNotes[0]['message']) !!}@if(count($rowNotes) > 1) (and {{ count($rowNotes) - 1 }} more)@endif
                </li>
            @endforeach
        </ul>
    </div>
@elseif($usedOcr)
    <div class="alert alert-success">
        Nothing looked misread. Spelling in the titles is worth a glance, since OCR can't tell a misspelt word.
    </div>
@endif


<form method="POST" action="{{ route('subjects.import.store') }}">

    @csrf

    @foreach($programs as $program)
        <input type="hidden" name="programs[]" value="{{ $program->id }}">
    @endforeach

    <div class="content-card">

        <div class="table-toolbar">

            <div>
                <h2>2. Review and import</h2>
                <span class="table-count">
                    {{ $newCount }} new · {{ $existingCount }} already in RoomLink
                    · for
                    @foreach($programs as $program)
                        <span class="program-tag">{{ $program->program_code }}</span>
                    @endforeach
                </span>
            </div>

            <label class="import-select-all">
                <input type="checkbox" data-select-all {{ $rows->every(fn ($row) => $row['import'] ?? true) ? 'checked' : '' }}>
                Select all
            </label>

        </div>

        <div class="table-responsive">

            @include('admin.subjects.partials.subject-table', ['mode' => 'import'])

        </div>

        <div class="import-footer">

            @if($text !== '')
                <details class="import-raw-text">
                    <summary>Show the text read from the document</summary>
                    <pre>{{ \Illuminate\Support\Str::limit($text, 20000) }}</pre>
                </details>
            @endif

            <div class="form-actions">
                <a href="{{ route('subjects.import.create') }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Import Selected Subjects</button>
            </div>

        </div>

    </div>

</form>

@endsection


@push('scripts')
<script src="{{ \App\Support\Asset::url('js/subject-review.js') }}"></script>
@endpush
