{{-- Account fields shared by the create and edit forms. Expects $faculties, $programs, $sections, $roles, $colleges and an optional $user or $role (preselected). --}}

<div class="form-row">

    <div class="form-group">

        <label for="employee_student_id">
            University ID
        </label>

        <input
            type="text"
            id="employee_student_id"
            data-from-faculty
            name="employee_student_id"
            value="{{ old('employee_student_id', $user->employee_student_id ?? '') }}"
            placeholder="Employee or student ID, e.g. FAC001 or 2024-0001"
            required
        >

        @error('employee_student_id')
            <span class="form-error">
                {{ $message }}
            </span>
        @enderror

    </div>


    <div class="form-group">

        <label for="role">
            Role
        </label>

        <select
            id="role"
            name="role"
            data-new-account="{{ isset($user) ? 'false' : 'true' }}"
            required
        >

            <option value="">
                Select a role
            </option>

            @foreach($roles as $value => $label)

                <option
                    value="{{ $value }}"
                    {{ old('role', $user->role ?? $role ?? '') === $value ? 'selected' : '' }}
                >
                    {{ $label }}
                </option>

            @endforeach

        </select>

        @error('role')
            <span class="form-error">
                {{ $message }}
            </span>
        @enderror

    </div>

</div>


<div class="form-row">

    <div class="form-group">

        <label for="first_name">
            First Name
        </label>

        <input
            type="text"
            id="first_name"
            data-from-faculty
            name="first_name"
            value="{{ old('first_name', $user->first_name ?? '') }}"
            required
        >

        @error('first_name')
            <span class="form-error">
                {{ $message }}
            </span>
        @enderror

    </div>


    <div class="form-group">

        <label for="middle_name">
            Middle Name
        </label>

        <input
            type="text"
            id="middle_name"
            data-from-faculty
            name="middle_name"
            value="{{ old('middle_name', $user->middle_name ?? '') }}"
        >

        @error('middle_name')
            <span class="form-error">
                {{ $message }}
            </span>
        @enderror

    </div>

</div>


<div class="form-row">

    <div class="form-group">

        <label for="last_name">
            Last Name
        </label>

        <input
            type="text"
            id="last_name"
            data-from-faculty
            name="last_name"
            value="{{ old('last_name', $user->last_name ?? '') }}"
            required
        >

        @error('last_name')
            <span class="form-error">
                {{ $message }}
            </span>
        @enderror

    </div>


    <div class="form-group" data-not-student>

        <label for="department">
            Department
        </label>

        <input
            type="text"
            id="department"
            data-from-faculty
            name="department"
            value="{{ old('department', $user->department ?? '') }}"
            placeholder="e.g. College of Computing"
        >

        @error('department')
            <span class="form-error">
                {{ $message }}
            </span>
        @enderror

    </div>


    <div class="form-group" data-student-only>

        <label for="program_id">
            Program
        </label>

        <select id="program_id" name="program_id">
            <option value="">Not set</option>
            @foreach($programs->groupBy(fn ($program) => $program->college?->college_name ?? 'Other programs') as $collegeName => $collegePrograms)
                <optgroup label="{{ $collegeName }}">
                    @foreach($collegePrograms as $program)
                        <option value="{{ $program->id }}" @selected((string) old('program_id', $user->program_id ?? '') === (string) $program->id)>{{ $program->program_code }} · {{ $program->program_name }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>

        @error('program_id')
            <span class="form-error">
                {{ $message }}
            </span>
        @enderror

    </div>

</div>


<div class="form-group">

    <label for="email">
        Email
    </label>

    <input
        type="email"
        id="email"
        data-from-faculty
        data-student-email="{{ \App\Models\User::STUDENT_EMAIL_DOMAIN }}"
        name="email"
        value="{{ old('email', $user->email ?? '') }}"
        placeholder="name@lnu.edu.ph"
        required
    >

    @error('email')
        <span class="form-error">
            {{ $message }}
        </span>
    @enderror

</div>


@php($chosenSections = array_map('strval', (array) old('sections', isset($user) ? $user->sections->pluck('id')->all() : [])))

<div class="form-group" data-student-sections>

    <span class="form-label" id="sections-label">
        Sections
    </span>

    <details class="check-dropdown" data-check-dropdown>

        <summary aria-labelledby="sections-label sections-chosen">
            <span id="sections-chosen" data-check-dropdown-text>Select sections</span>
        </summary>

        <div class="check-dropdown-panel" role="group" aria-labelledby="sections-label">
            @forelse($sections->groupBy(fn ($section) => $section->program?->program_code ?? 'Program not set') as $programCode => $programSections)
                <strong>{{ $programCode }}</strong>
                @foreach($programSections as $section)
                    <label>
                        <input type="checkbox" name="sections[]" value="{{ $section->id }}" @checked(in_array((string) $section->id, $chosenSections, true))>
                        <span>{{ $section->section_name }}</span>
                    </label>
                @endforeach
            @empty
                <p>No sections yet. Add them in Curriculum first.</p>
            @endforelse
        </div>

    </details>

    <span class="form-help">
        The student's classes. Tick more than one for an irregular student.
        The Faculty Locator shows them only the faculty teaching these sections.
    </span>

    @error('sections')
        <span class="form-error">{{ $message }}</span>
    @enderror
    @error('sections.*')
        <span class="form-error">{{ $message }}</span>
    @enderror

</div>


<div class="form-group" data-college-admin-only>

    <label for="college_id">
        College
    </label>

    <select id="college_id" name="college_id">
        <option value="">Select the college they manage</option>
        @foreach($colleges as $college)
            <option value="{{ $college->id }}" @selected((string) old('college_id', $user->college_id ?? '') === (string) $college->id)>{{ $college->college_name }} ({{ $college->college_code }})</option>
        @endforeach
    </select>

    <span class="form-help">
        A College Administrator manages only this college's programs, subjects, sections, faculty, classes and
        their rooms' issues.
    </span>

    @error('college_id')
        <span class="form-error">
            {{ $message }}
        </span>
    @enderror

</div>


<div class="form-group" data-faculty-only>

    <label for="faculty_id">
        Linked Faculty Record
    </label>

    <select
        id="faculty_id"
        name="faculty_id"
    >

        <option value="">
            Not linked
        </option>

        @foreach($faculties as $faculty)

            <option
                value="{{ $faculty->id }}"
                data-details="{{ json_encode($faculty->accountDetails()) }}"
                {{ (string) old('faculty_id', $user->faculty->id ?? '') === (string) $faculty->id ? 'selected' : '' }}
            >
                {{ $faculty->full_name }} ({{ $faculty->employee_id }})
            </option>

        @endforeach

    </select>

    <span class="form-help">
        Linking gives the account the faculty member's schedules, and its name, employee number, email and department
        then follow the Faculty page; change them there.
        Records already linked to another account are not listed.
    </span>

    @error('faculty_id')
        <span class="form-error">
            {{ $message }}
        </span>
    @enderror

</div>


@push('scripts')
<script>
    (function () {
        var role = document.getElementById('role');
        var facultyOnly = document.querySelector('[data-faculty-only]');
        var record = document.getElementById('faculty_id');
        var fields = document.querySelectorAll('[data-from-faculty]');
        var studentId = document.getElementById('employee_student_id');
        var email = document.getElementById('email');

        // A linked faculty account shows the faculty record's details, which can't be changed here.
        // A student's email is their student ID at the university's domain.
        var studentOnly = document.querySelector('[data-student-only]');
        var notStudent = document.querySelector('[data-not-student]');
        var collegeAdminOnly = document.querySelector('[data-college-admin-only]');
        var studentSections = document.querySelector('[data-student-sections]');

        function sync() {
            facultyOnly.hidden = role.value !== 'faculty';
            studentSections.hidden = role.value !== 'student';
            collegeAdminOnly.hidden = role.value !== '{{ \App\Models\User::ROLE_COLLEGE_ADMIN }}';
            document.getElementById('college_id').required = ! collegeAdminOnly.hidden;
            studentOnly.hidden = role.value !== 'student';
            notStudent.hidden = role.value === 'student';

            var option = record.selectedOptions[0];
            var details = role.value === 'faculty' && option && option.dataset.details ? JSON.parse(option.dataset.details) : null;

            fields.forEach(function (field) {
                field.readOnly = details !== null && field.name in details;
                field.title = field.readOnly ? 'Kept on the Faculty page' : '';

                if (field.readOnly) {
                    field.value = details[field.name] || '';
                }
            });

            if (role.value === 'student') {
                email.readOnly = true;
                email.title = 'A student\'s email is their student ID';
                email.value = studentId.value.trim() ? studentId.value.trim().toLowerCase() + '@' + email.dataset.studentEmail : '';
            }
        }

        // Details typed for one role must not end up on another, so changing
        // the role starts the form again: empty for a new account, or the
        // account's saved details when editing.
        function startAgain() {
            var isNew = role.dataset.newAccount === 'true';

            fields.forEach(function (field) {
                field.value = isNew ? '' : field.defaultValue;
            });

            // Editing keeps the record the account was linked to, if any.
            record.value = isNew ? '' : (Array.prototype.find.call(record.options, function (item) { return item.defaultSelected; }) || { value: '' }).value;
            document.getElementById('program_id').value = isNew ? '' : (Array.prototype.find.call(document.getElementById('program_id').options, function (item) { return item.defaultSelected; }) || { value: '' }).value;
            sync();
        }

        // The Sections dropdown shows what is ticked, and closes on a click
        // outside it or Escape.
        var dropdown = document.querySelector('[data-check-dropdown]');
        var dropdownText = dropdown.querySelector('[data-check-dropdown-text]');

        function showChosen() {
            var names = Array.prototype.map.call(dropdown.querySelectorAll('input:checked'), function (box) {
                return box.parentNode.textContent.trim();
            });

            dropdownText.textContent = names.length ? names.join(', ') : 'Select sections';
        }

        dropdown.addEventListener('change', showChosen);
        document.addEventListener('click', function (event) {
            if (!dropdown.contains(event.target)) {
                dropdown.open = false;
            }
        });
        dropdown.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && dropdown.open) {
                dropdown.open = false;
                dropdown.querySelector('summary').focus();
            }
        });
        showChosen();

        role.addEventListener('change', startAgain);
        record.addEventListener('change', sync);
        studentId.addEventListener('input', sync);
        sync();
    })();
</script>
@endpush
