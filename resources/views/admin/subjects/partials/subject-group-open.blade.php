{{-- Opens a year-and-semester group of a subject table; the heading sets the year and semester of its rows. --}}
<tbody class="import-term" data-term-group>

    <tr class="import-term-heading">
        <th colspan="4" scope="rowgroup">
            <div>
                <select data-group-field="year_level" aria-label="Year level of these subjects" @class(['import-term-select', 'import-input-flagged' => $groupFlagged ?? false])>
                    <option value="">Year level not set</option>
                    @foreach(\App\Models\Subject::YEAR_LEVELS as $value => $label)
                        <option value="{{ $value }}" @selected($groupYear === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <span aria-hidden="true">·</span>
                <select data-group-field="semester" aria-label="Semester of these subjects" @class(['import-term-select', 'import-input-flagged' => $groupFlagged ?? false])>
                    <option value="">Semester not set</option>
                    @foreach(\App\Models\Subject::SEMESTERS as $value => $label)
                        <option value="{{ $value }}" @selected($groupSemester === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <span class="table-secondary" data-group-count>{{ $count }} {{ Str::plural('subject', $count) }}</span>

                @if($mode === 'edit')
                    <button type="button" class="action-view import-term-add" data-add-row>+ Subject</button>
                @endif
            </div>
        </th>
    </tr>
