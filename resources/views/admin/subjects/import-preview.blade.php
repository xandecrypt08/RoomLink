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

            <table class="roomlink-table import-table">

                {{-- Fixed widths for the short columns; the title takes the rest. --}}
                <colgroup>
                    <col class="import-col-check">
                    <col class="import-col-code">
                    <col>
                    <col class="import-col-term">
                    <col class="import-col-term">
                    <col class="import-col-status">
                </colgroup>

                <thead>
                    <tr>
                        <th class="import-check-cell">Import</th>
                        <th>Course No.</th>
                        <th>Descriptive Title</th>
                        <th>Year Level</th>
                        <th>Semester</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                    @foreach($rows as $index => $row)

                        @php($rowNotes = $notes[$index] ?? [])
                        @php($flagged = array_unique(array_column($rowNotes, 'field')))

                        <tr id="import-row-{{ $index }}" @class(['import-flagged' => $rowNotes !== []]) data-import-row="{{ $index }}">

                            <td class="import-check-cell">
                                <input
                                    type="checkbox"
                                    name="rows[{{ $index }}][import]"
                                    value="1"
                                    aria-label="Import {{ $row['code'] }}"
                                    data-row-check
                                    {{ ($row['import'] ?? true) ? 'checked' : '' }}
                                >
                            </td>

                            <td>
                                <input
                                    type="text"
                                    name="rows[{{ $index }}][code]"
                                    value="{{ $row['code'] }}"
                                    maxlength="50"
                                    @class(['import-input', 'import-code', 'import-input-flagged' => in_array('code', $flagged, true)])
                                    aria-label="Course No."
                                    data-field="code"
                                >
                                @if(! empty($row['read_as']))
                                    <input type="hidden" name="rows[{{ $index }}][read_as]" value="{{ $row['read_as'] }}">
                                @endif
                            </td>

                            <td>
                                <input
                                    type="text"
                                    name="rows[{{ $index }}][title]"
                                    value="{{ $row['existing']?->subject_name ?? $row['title'] }}"
                                    maxlength="150"
                                    @class(['import-input', 'import-input-flagged' => in_array('title', $flagged, true)])
                                    aria-label="Descriptive Title"
                                    data-field="title"
                                    @if($row['existing']) readonly title="Already in RoomLink; edit it from Subjects." @endif
                                >
                            </td>

                            <td>
                                <select name="rows[{{ $index }}][year_level]" @class(['import-input', 'import-input-flagged' => in_array('year', $flagged, true)]) data-field="year" aria-label="Year level of {{ $row['code'] }}">
                                    <option value="">Not set</option>
                                    @foreach(\App\Models\Subject::YEAR_LEVELS as $value => $label)
                                        <option value="{{ $value }}" @selected(($row['year_level'] ?? null) === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </td>

                            <td>
                                <select name="rows[{{ $index }}][semester]" @class(['import-input', 'import-input-flagged' => in_array('year', $flagged, true)]) data-field="year" aria-label="Semester of {{ $row['code'] }}">
                                    <option value="">Not set</option>
                                    @foreach(\App\Models\Subject::SEMESTERS as $value => $label)
                                        <option value="{{ $value }}" @selected(($row['semester'] ?? null) === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </td>

                            <td class="nowrap">
                                @if($row['existing'])
                                    <span class="status-badge status-neutral">Already exists</span>
                                    <div class="table-secondary">Programs will be added</div>
                                @else
                                    <span class="status-badge status-available">New</span>
                                @endif
                            </td>

                        </tr>

                        @if($rowNotes !== [])
                            <tr class="import-note" data-note-for="{{ $index }}">
                                <td></td>
                                <td colspan="5">
                                    <ul>
                                        @foreach($rowNotes as $note)
                                            <li data-note-field="{{ $note['field'] }}">
                                                <span>{!! $explain($note['message']) !!}</span>
                                                @if(isset($note['find']))
                                                    <button type="button" class="action-view" data-fix-find="{{ $note['find'] }}" data-fix-replace="{{ $note['replace'] }}">
                                                        @if($note['replace'] === '')
                                                            Remove <code class="import-char">{{ $note['find'] }}</code>
                                                        @else
                                                            Use <code class="import-char">{{ $note['replace'] }}</code>
                                                        @endif
                                                    </button>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                </td>
                            </tr>
                        @endif

                    @endforeach

                </tbody>

            </table>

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
<script>
    (function () {
        var selectAll = document.querySelector('[data-select-all]');
        var checks = document.querySelectorAll('[data-row-check]');

        /* Rows that may have been read wrong: a note goes quiet once its field is changed. */
        var summary = document.querySelector('[data-import-checks]');

        function refreshSummary() {
            if (!summary) {
                return;
            }

            var open = document.querySelectorAll('[data-note-for]:not(.is-resolved)').length;

            summary.querySelector('[data-checks-count]').textContent = open === 0
                ? 'All flagged rows have been looked at.'
                : open + ' row' + (open === 1 ? '' : 's') + ' may have been read wrong.';
            summary.classList.toggle('is-done', open === 0);
        }

        document.querySelectorAll('[data-note-for]').forEach(function (noteRow) {
            var index = noteRow.dataset.noteFor;
            var row = document.querySelector('[data-import-row="' + index + '"]');
            var link = document.querySelector('[data-check-link="' + index + '"]');

            function resolve(field) {
                noteRow.querySelectorAll('[data-note-field="' + field + '"]').forEach(function (item) { item.classList.add('is-resolved'); });
                row.querySelectorAll('[data-field="' + field + '"]').forEach(function (input) { input.classList.remove('import-input-flagged'); });

                if (!noteRow.querySelector('[data-note-field]:not(.is-resolved)')) {
                    noteRow.classList.add('is-resolved');
                    row.classList.remove('import-flagged');

                    if (link) {
                        link.classList.add('is-resolved');
                    }
                }

                refreshSummary();
            }

            row.querySelectorAll('[data-field]').forEach(function (input) {
                input.addEventListener('change', function () { resolve(input.dataset.field); });
            });

            // Unticking a row (it isn't a subject) settles it too.
            row.querySelector('[data-row-check]').addEventListener('change', function (event) {
                if (!event.target.checked) {
                    ['code', 'title', 'year'].forEach(resolve);
                }
            });

            noteRow.querySelectorAll('[data-fix-find]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var title = row.querySelector('[data-field="title"]');

                    title.value = title.value.split(button.dataset.fixFind).join(button.dataset.fixReplace).replace(/\s{2,}/g, ' ').replace(/^[\s\-–—]+/, '').trim();
                    title.dispatchEvent(new Event('change'));
                    button.remove();
                });
            });
        });

        if (!selectAll) {
            return;
        }

        selectAll.addEventListener('change', function () {
            checks.forEach(function (check) { check.checked = selectAll.checked; });
        });

        checks.forEach(function (check) {
            check.addEventListener('change', function () {
                selectAll.checked = Array.prototype.every.call(checks, function (c) { return c.checked; });
            });
        });
    })();
</script>
@endpush
