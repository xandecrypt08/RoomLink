{{-- The faculty unit a member belongs to, listed by college and group. --}}
@php($typed ??= null)

<label for="department_id">
    College &amp; Unit
</label>

<select id="department_id" name="department_id">

    <option value="">Not in a unit yet</option>

    @foreach($departments->groupBy(fn ($department) => $department->college->college_name.($department->department_group ? ' — '.$department->department_group : '')) as $label => $units)
        <optgroup label="{{ $label }}">
            @foreach($units as $department)
                <option value="{{ $department->id }}" @selected((string) $selected === (string) $department->id)>
                    {{ $department->department_name }}
                </option>
            @endforeach
        </optgroup>
    @endforeach

</select>

@if(blank($selected) && filled($typed))
    <span class="form-help">
        Department typed before: {{ $typed }}. Choose the unit it belongs to.
    </span>
@endif

@error('department_id')
    <span class="form-error">
        {{ $message }}
    </span>
@enderror
