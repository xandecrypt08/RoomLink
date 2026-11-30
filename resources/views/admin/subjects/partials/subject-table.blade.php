{{--
    A subject table grouped by year and semester, like a prospectus. Used to
    review an import ($mode 'import') and to edit a program's subjects ($mode
    'edit'). Expects $rows, $notes, $explain and $mode.
--}}
<table class="roomlink-table import-table">

    {{-- Fixed widths for the short columns; the title takes the rest. --}}
    <colgroup>
        <col class="import-col-check">
        <col class="import-col-code">
        <col>
        <col class="import-col-status">
    </colgroup>

    <thead>
        <tr>
            <th class="import-check-cell">{{ $mode === 'edit' ? 'Keep' : 'Import' }}</th>
            <th>Course No.</th>
            <th>Descriptive Title</th>
            <th>Status</th>
        </tr>
    </thead>

    {{-- Grouped like the prospectus: each year and semester, in the document's order; rows without a year last. --}}
    @php($groups = $rows->groupBy(fn ($row) => ($row['year_level'] ?? 0).'-'.($row['semester'] ?? 0), true)->sortBy(fn ($group, $key) => str_starts_with($key, '0-') ? 1 : 0))

    @foreach($groups as $groupKey => $group)

        @php([$groupYear, $groupSemester] = array_map('intval', explode('-', $groupKey)))
        @php($groupFlagged = collect($group)->keys()->contains(fn ($index) => in_array('year', array_column($notes[$index] ?? [], 'field'), true)))

        @include('admin.subjects.partials.subject-group-open', ['groupYear' => $groupYear, 'groupSemester' => $groupSemester, 'groupFlagged' => $groupFlagged, 'count' => count($group)])


        @foreach($group as $index => $row)

            @include('admin.subjects.partials.subject-row', ['index' => $index, 'row' => $row])

        @endforeach

        </tbody>

    @endforeach

</table>
