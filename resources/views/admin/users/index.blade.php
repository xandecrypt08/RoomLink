@extends('layouts.admin')

@section('title', 'User Accounts')

@section('content')

<div data-record-page>

<div class="page-header">

    <div>

        <span class="page-eyebrow">SYSTEM</span>

        <h1>User Accounts</h1>

        <p>
            @if(auth()->user()->isCollegeAdmin())
                Manage login accounts for the faculty members and students of {{ auth()->user()->college?->college_name }}.
            @else
                Manage login accounts for administrators, faculty members, and students.
            @endif
        </p>

    </div>

    <div class="page-header-actions">

        @if($role === 'student')
            <button
                type="button"
                class="btn btn-secondary"
                data-open="students"
                data-title="Import Students"
                @if(request()->boolean('import')) data-open-now @endif
            >
                Import Students
            </button>
        @endif

        <a
            href="{{ route('users.create', ['role' => $role === 'admin' ? \App\Models\User::ROLE_COLLEGE_ADMIN : $role]) }}"
            class="btn-primary"
        >
            + Add {{ $role === 'admin' ? 'Administrator' : \App\Models\User::ROLES[$role] }}
        </a>

    </div>

</div>


@if(session('success'))

    <div class="alert-success">
        {{ session('success') }}
    </div>

@endif


@if(session('error'))

    <div class="alert-error">
        {{ session('error') }}
    </div>

@endif


<nav class="page-tabs" aria-label="Account types">

    @foreach($pages as $value => $label)

        <a
            href="{{ route('users.index', array_filter(['role' => $value, 'search' => $search])) }}"
            class="{{ $role === $value ? 'active' : '' }}"
            @if($role === $value) aria-current="page" @endif
        >
            <x-icon :name="['admin' => 'shield', 'faculty' => 'user', 'student' => 'graduation-cap'][$value]" />
            {{ $label }}
            <span class="page-tab-count">{{ $counts[$value] ?? 0 }}</span>
        </a>

    @endforeach

</nav>


<div class="content-card">

    <div class="table-toolbar">

        <div>

            <h2>{{ \App\Models\User::ROLE_PAGES[$role] }}</h2>

            <span class="table-count">
                {{ $users->total() }}
                account{{ $users->total() != 1 ? 's' : '' }}
            </span>

        </div>


        <form
            method="GET"
            action="{{ route('users.index') }}"
            class="table-search"
        >

            <input
                type="hidden"
                name="role"
                value="{{ $role }}"
            >

            <input
                type="text"
                name="search"
                value="{{ $search }}"
                placeholder="Search name, ID, or email..."
            >

            <button
                type="submit"
                class="btn-secondary"
            >
                Search
            </button>

        </form>

    </div>


    @if($users->count())

        <div class="table-responsive">

            <table class="roomlink-table">

                <thead>

                    <tr>

                        <th>Name</th>
                        <th>{{ $role === 'student' ? 'Student Number' : 'Employee Number' }}</th>
                        <th>{{ match ($role) { 'student' => 'Program', 'admin' => 'College / Department', default => 'Department' } }}</th>
                        @if($role === 'faculty')
                            <th>Faculty Record</th>
                        @endif
                        <th>Status</th>
                        <th>Actions</th>

                    </tr>

                </thead>


                <tbody>

                    @php($previousGroup = null)

                    @foreach($users as $user)

                        {{-- Faculty by department or unit, students by program. --}}
                        @php($group = match ($role) {
                            'faculty' => $user->faculty?->departmentUnit
                                ? $user->faculty->departmentUnit->college->college_code.' · '.$user->faculty->departmentUnit->department_name
                                : ($user->faculty ? 'Not in a unit yet' : 'No faculty record'),
                            'student' => $user->program ? $user->program->program_code.' · '.$user->program->program_name : 'Program not set',
                            'admin' => $user->isSuperAdmin() ? 'Super Administrator' : 'College Administrators',
                            default => null,
                        })

                        @if($group !== null && $group !== $previousGroup)
                            <tr class="account-group-heading">
                                <th colspan="{{ $role === 'faculty' ? 6 : 5 }}" scope="rowgroup">{{ $group }}</th>
                            </tr>
                            @php($previousGroup = $group)
                        @endif

                        <tr>

                            <td>

                                <div class="table-primary">
                                    {{ $user->full_name }}
                                </div>

                                <div class="table-secondary">
                                    {{ $user->email }}
                                </div>

                                @if($role === 'student' && $user->sections->isNotEmpty())
                                    <div class="table-secondary">
                                        {{ Str::plural('Section', $user->sections->count()) }}: {{ $user->sections->pluck('section_name')->sort()->implode(', ') }}
                                    </div>
                                @endif

                            </td>


                            <td>

                                <span class="code-badge">
                                    {{ $user->employee_student_id }}
                                </span>

                            </td>


                            <td>
                                @if($user->isCollegeAdmin())
                                    {{ $user->college?->college_name ?? '—' }}
                                @else
                                    {{ $user->department ?: '—' }}
                                @endif
                            </td>


                            @if($role === 'faculty')

                                <td>

                                    @if($user->faculty)
                                        {{ $user->faculty->full_name }}
                                    @else
                                        <span class="table-secondary">Not linked</span>
                                    @endif

                                </td>

                            @endif


                            <td>

                                <span class="status-badge {{ $user->is_active ? 'status-available' : 'status-maintenance' }}">
                                    {{ $user->is_active ? 'Active' : 'Deactivated' }}
                                </span>

                            </td>


                            <td>

                                <div class="table-actions">

                                    <a
                                        href="{{ route('users.edit', $user) }}"
                                        class="action-edit"
                                    >
                                        Edit
                                    </a>

                                    @unless($user->is(auth()->user()))

                                        <form
                                            method="POST"
                                            action="{{ route('users.active', $user) }}"
                                            onsubmit="return confirm('{{ $user->is_active ? 'Deactivate' : 'Reactivate' }} this account?');"
                                        >

                                            @csrf
                                            @method('PATCH')

                                            <button
                                                type="submit"
                                                class="{{ $user->is_active ? 'action-delete' : 'action-view' }}"
                                            >
                                                {{ $user->is_active ? 'Deactivate' : 'Reactivate' }}
                                            </button>

                                        </form>

                                        @unless($user->is_active)
                                            <form
                                                method="POST"
                                                action="{{ route('users.destroy', $user) }}"
                                                onsubmit="return confirm('Delete the account for {{ addslashes($user->full_name) }}? This cannot be undone. Their ID number {{ addslashes($user->employee_student_id) }} can then be used for a new account.');"
                                            >
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="action-delete">Delete</button>
                                            </form>
                                        @endunless

                                    @endunless

                                </div>

                            </td>

                        </tr>

                    @endforeach

                </tbody>

            </table>

        </div>


        <div class="table-pagination">
            {{ $users->links() }}
        </div>

    @else

        <div class="empty-state">

            <div class="empty-state-icon">
                <x-icon name="shield" />
            </div>

            <h3>No accounts found</h3>

            <p>
                {{ $search ? 'Nothing here matches your search. Check the other pages above.' : 'Add the first account with the button above.' }}
            </p>

        </div>

    @endif

</div>

@if($role === 'student')

    <x-record-dialog kind="students" :store-url="route('users.import.preview')" submit="Find Students" :upload="true">
        <div class="form-group">
            <label for="student_document">Class or enrolment list <span class="required">*</span></label>
            <input type="file" id="student_document" name="document" accept=".pdf,.xlsx,.csv,.docx,.txt,.jpg,.jpeg,.png,.webp,application/pdf,image/*" required>
            <span class="form-help">
                PDF, Excel (.xlsx or .csv), Word (.docx), or a photo. Up to 25 MB. Each row needs a student ID and a name.
                You review every student before any account is made.
            </span>
        </div>
        <div class="form-group">
            <label for="student_program">Program</label>
            <select id="student_program" name="program_id" @if(auth()->user()->isCollegeAdmin()) required @endif>
                <option value="">Not set</option>
                @foreach($programs->groupBy(fn ($program) => $program->college?->college_name ?? 'Other programs') as $collegeName => $collegePrograms)
                    <optgroup label="{{ $collegeName }}">
                        @foreach($collegePrograms as $program)
                            <option value="{{ $program->id }}">{{ $program->program_code }} · {{ $program->program_name }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
            <span class="form-help">{{ auth()->user()->isCollegeAdmin() ? 'Given to every student in this list.' : 'Optional, given to every student in this list.' }} Students are listed by program.</span>
        </div>
        <p class="form-help">
            Each student's email will be their student ID, for example 2401361{{ '@'.\App\Models\User::STUDENT_EMAIL_DOMAIN }}.
        </p>
    </x-record-dialog>

    @if($errors->any())
        <script type="application/json" data-old-input>@json(session()->getOldInput())</script>
    @endif

@endif

</div>

@endsection


@push('scripts')
<script src="{{ \App\Support\Asset::url('js/record-dialogs.js') }}"></script>
@endpush
