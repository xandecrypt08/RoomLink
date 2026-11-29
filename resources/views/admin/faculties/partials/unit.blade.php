{{-- One faculty unit on the Faculty page: its heading, then its members. --}}
<tbody
    class="subject-group faculty-unit"
    id="{{ $id }}"
    data-faculty-unit
    data-college="{{ $collegeId }}"
    data-group="{{ $group }}"
    data-search="{{ mb_strtolower($title.' '.$group) }}"
>

    <tr class="subject-group-heading">
        <td colspan="4">
            <div>
                <span>
                    <strong>{{ $title }}</strong>
                    <span class="table-secondary">{{ $faculties->count() }} {{ Str::plural('member', $faculties->count()) }}</span>
                </span>

                @if($addUrl)
                    <div class="table-actions">
                        <a href="{{ $addUrl }}" class="action-view">+ Faculty</a>
                    </div>
                @endif
            </div>
        </td>
    </tr>

    {{-- An empty unit is just its heading, which says 0 members. --}}
    @foreach($faculties as $faculty)

        <tr
            data-faculty
            data-search="{{ mb_strtolower($faculty->full_name.' '.$faculty->employee_id.' '.$faculty->email.' '.$faculty->department) }}"
        >
            <td>
                <div class="table-primary">
                    {{ $faculty->full_name }}
                </div>
                <div class="table-secondary">
                    {{ $faculty->email ?: 'No email provided' }}
                    @if($addUrl === null && $faculty->department)
                        · {{ $faculty->department }}
                    @endif
                </div>
            </td>
            <td>
                <span class="code-badge">
                    {{ $faculty->employee_id }}
                </span>
            </td>
            <td>
                <span class="count-badge">
                    {{ $faculty->class_sessions_count }}
                </span>
            </td>
            <td>
                <div class="table-actions">
                    <a
                        href="{{ route('faculties.show', $faculty) }}"
                        class="action-view"
                    >
                        View
                    </a>
                    <a
                        href="{{ route('faculties.edit', $faculty) }}"
                        class="action-edit"
                    >
                        Edit
                    </a>
                    <form
                        method="POST"
                        action="{{ route('faculties.destroy', $faculty) }}"
                        onsubmit="return confirm('Delete this faculty member?');"
                    >
                        @csrf
                        @method('DELETE')
                        <button
                            type="submit"
                            class="action-delete"
                        >
                            Delete
                        </button>
                    </form>
                </div>
            </td>
        </tr>

    @endforeach

</tbody>
