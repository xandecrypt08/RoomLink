{{-- One subject of a subject table, with its notes. Expects $index, $row, $notes, $explain and $mode. --}}
@php($rowNotes = $notes[$index] ?? [])
@php($flagged = array_unique(array_column($rowNotes, 'field')))

<tr id="import-row-{{ $index }}" @class(['import-flagged' => $rowNotes !== []]) data-import-row="{{ $index }}">

    <td class="import-check-cell">
        <input
            type="checkbox"
            name="rows[{{ $index }}][{{ $mode === 'edit' ? 'keep' : 'import' }}]"
            value="1"
            aria-label="{{ $mode === 'edit' ? 'Keep' : 'Import' }} {{ $row['code'] }}"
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
        @if(! empty($row['id']))
            <input type="hidden" name="rows[{{ $index }}][id]" value="{{ $row['id'] }}">
        @endif
        @if(! empty($row['read_as']))
            <input type="hidden" name="rows[{{ $index }}][read_as]" value="{{ $row['read_as'] }}">
        @endif
        {{-- Set from the group heading. --}}
        <input type="hidden" name="rows[{{ $index }}][year_level]" value="{{ $row['year_level'] ?? '' }}" data-field="year" data-term="year_level">
        <input type="hidden" name="rows[{{ $index }}][semester]" value="{{ $row['semester'] ?? '' }}" data-field="year" data-term="semester">
    </td>

    <td>
        <input
            type="text"
            name="rows[{{ $index }}][title]"
            value="{{ ($row['existing'] ?? null)?->subject_name ?? $row['title'] }}"
            maxlength="150"
            @class(['import-input', 'import-input-flagged' => in_array('title', $flagged, true)])
            aria-label="Descriptive Title"
            data-field="title"
            @if($mode !== 'edit' && $row['existing']) readonly title="Already in RoomLink; edit it from Subjects." @endif
        >
    </td>

    <td class="nowrap">
        @if($mode === 'edit')
            @if(empty($row['id']))
                <span class="status-badge status-available">New</span>
            @elseif(! empty($row['shared_with']))
                <span class="table-secondary" title="Changing the code or title changes it for these programs too">Also in {{ implode(', ', $row['shared_with']) }}</span>
            @endif
            @if(! empty($row['class_sessions']))
                <div class="table-secondary">{{ $row['class_sessions'] }} {{ Str::plural('class', $row['class_sessions']) }}</div>
            @endif
        @elseif($row['existing'])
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
        <td colspan="3">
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
