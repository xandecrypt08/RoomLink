@extends('layouts.admin')

@section('title', 'Review Students')

@section('content')

@php
    $existingCount = $rows->where('existing', true)->count();
    $newCount = $rows->count() - $existingCount;
@endphp

<div class="page-header">

    <div>
        <span class="page-eyebrow">SYSTEM</span>
        <h1>Review Students</h1>
        <p>
            Found {{ $rows->count() }} student{{ $rows->count() !== 1 ? 's' : '' }} in {{ $fileName }}{{ $pages > 1 ? " ({$pages} pages)" : '' }}.
            Check the IDs and names, untick anyone who isn't a student, then create their accounts.
        </p>
    </div>

    <div class="page-header-actions">
        <a href="{{ route('users.import.create') }}" class="btn btn-secondary">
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
        Some of this list was read from pictures, so a letter or digit may be misread.
        Compare the IDs and names with the list before creating the accounts.
    </div>
@endif


<form method="POST" action="{{ route('users.import.store') }}" data-student-import>

    @csrf

    <input type="hidden" name="department" value="{{ $department }}">

    <div class="content-card">

        <div class="table-toolbar">

            <div>
                <h2>Review and create accounts</h2>
                <span class="table-count">
                    {{ $newCount }} new · {{ $existingCount }} already {{ $existingCount === 1 ? 'has an account' : 'have accounts' }}
                    @if($department)
                        · {{ $department }}
                    @endif
                </span>
            </div>

            <label class="import-select-all">
                <input type="checkbox" data-select-all {{ $rows->where('existing', false)->every(fn ($row) => $row['import']) ? 'checked' : '' }}>
                Select all
            </label>

        </div>

        <div class="table-responsive">

            <table class="roomlink-table import-table">

                <colgroup>
                    <col class="import-col-check">
                    <col class="import-col-code">
                    <col>
                    <col>
                    <col class="import-col-code">
                    <col>
                    <col class="import-col-status">
                </colgroup>

                <thead>
                    <tr>
                        <th class="import-check-cell">Import</th>
                        <th>Student ID</th>
                        <th>Last Name</th>
                        <th>First Name</th>
                        <th>Middle Name</th>
                        <th>Email</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                    @foreach($rows as $index => $row)

                        <tr data-student-row>

                            <td class="import-check-cell">
                                <input
                                    type="checkbox"
                                    name="rows[{{ $index }}][import]"
                                    value="1"
                                    aria-label="Create an account for {{ $row['first_name'] }} {{ $row['last_name'] }}"
                                    @unless($row['existing']) data-row-check @endunless
                                    @checked($row['import'])
                                    @disabled($row['existing'])
                                >
                            </td>

                            @foreach(['student_id' => ['Student ID', 50], 'last_name' => ['Last Name', 100], 'first_name' => ['First Name', 100], 'middle_name' => ['Middle Name', 100]] as $field => [$label, $length])
                                <td>
                                    <input
                                        type="text"
                                        name="rows[{{ $index }}][{{ $field }}]"
                                        value="{{ $row[$field] }}"
                                        maxlength="{{ $length }}"
                                        class="import-input @if($field === 'student_id') import-code @endif"
                                        aria-label="{{ $label }}"
                                        @if($field === 'student_id') data-student-id @endif
                                        @if($row['existing']) readonly title="Already has an account; edit it from User Accounts." @endif
                                    >
                                </td>
                            @endforeach

                            <td class="table-secondary nowrap" data-student-email>{{ $row['email'] }}</td>

                            <td class="nowrap">
                                @if($row['existing'])
                                    <span class="status-badge status-neutral">Has an account</span>
                                @else
                                    <span class="status-badge status-available">New</span>
                                @endif
                            </td>

                        </tr>

                    @endforeach

                </tbody>

            </table>

        </div>

        <div class="import-footer">

            <div class="form-row">

                <div class="form-group">
                    <label for="password">First sign-in password <span class="required">*</span></label>
                    <input type="password" id="password" name="password" autocomplete="new-password" minlength="8" required>
                    <span class="form-help">
                        The same for every student in this list, at least 8 characters. They sign in with their
                        student ID email and can change it in My Profile.
                    </span>
                    @error('password')
                        <span class="form-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="password_confirmation">Confirm Password <span class="required">*</span></label>
                    <input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" minlength="8" required>
                </div>

            </div>

            @if($text !== '')
                <details class="import-raw-text">
                    <summary>Show the text read from the list</summary>
                    <pre>{{ \Illuminate\Support\Str::limit($text, 20000) }}</pre>
                </details>
            @endif

            <div class="form-actions">
                <a href="{{ route('users.index', ['role' => 'student']) }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Create Student Accounts</button>
            </div>

        </div>

    </div>

</form>

@endsection


@push('scripts')
<script>
    (function () {
        var form = document.querySelector('[data-student-import]');
        var selectAll = form.querySelector('[data-select-all]');
        var checks = form.querySelectorAll('[data-row-check]');
        var domain = @json(\App\Models\User::STUDENT_EMAIL_DOMAIN);

        selectAll.addEventListener('change', function () {
            checks.forEach(function (check) { check.checked = selectAll.checked; });
        });

        checks.forEach(function (check) {
            check.addEventListener('change', function () {
                selectAll.checked = Array.prototype.every.call(checks, function (c) { return c.checked; });
            });
        });

        // The email follows a corrected student ID.
        form.querySelectorAll('[data-student-row]').forEach(function (row) {
            var id = row.querySelector('[data-student-id]');
            var email = row.querySelector('[data-student-email]');

            id.addEventListener('input', function () {
                email.textContent = id.value.trim() ? id.value.trim().toLowerCase() + '@' + domain : '';
            });
        });
    })();
</script>
@endpush
