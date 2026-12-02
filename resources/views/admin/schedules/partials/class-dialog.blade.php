{{--
    The class form, shared by Class Sessions and My Schedule. Expects $storeUrl,
    $updateUrl (with __ID__), $term, $rooms, $subjects and $sections; $faculties
    is null on My Schedule, where every class is the faculty member's own and
    active.
--}}
<x-record-dialog kind="session" :store-url="$storeUrl" :update-url="$updateUrl">

    <input type="hidden" name="academic_term_id" value="{{ $term->id }}">

    <div class="form-row">
        <div class="form-group">
            <label for="subject_code">Course No. <span class="required">*</span></label>
            <input type="text" id="subject_code" name="subject_code" list="subject-codes" maxlength="50" placeholder="e.g. IT-109" autocomplete="off" required>
        </div>
        <div class="form-group">
            <label for="section_name">Section <span class="required">*</span></label>
            <input type="text" id="section_name" name="section_name" list="section-names" maxlength="100" placeholder="e.g. AI21" autocomplete="off" required>
            <span class="form-help" data-new-section hidden>New section, created when you save.</span>
        </div>
    </div>

    <div class="form-group">
        <label for="subject_name">Descriptive Title</label>
        <input type="text" id="subject_name" name="subject_name" maxlength="150" autocomplete="off">
        <span class="form-help" data-new-subject hidden>New subject, created when you save.</span>
    </div>

    @if($faculties !== null)
    <div class="form-group">
        <label for="faculty_id">Faculty <span class="required">*</span></label>
        <select id="faculty_id" name="faculty_id" required>
            <option value="">Select faculty</option>
            @foreach($faculties as $faculty)
                <option value="{{ $faculty->id }}">{{ $faculty->last_name }}, {{ $faculty->first_name }}</option>
            @endforeach
        </select>

        <span class="form-help">
            Not listed? <a href="{{ route('faculties.create') }}">Add them on the Faculty page</a> first; that also makes their login account.
        </span>
    </div>
    @endif

    <div class="form-group">
        <label>Days <span class="required">*</span></label>
        <div class="day-options">
            @foreach(\App\Models\ClassSession::DAY_NAMES as $code => $name)
                <label class="day-option">
                    <input type="checkbox" name="days[]" value="{{ $code }}" aria-label="{{ $name }}">
                    <span>{{ Str::substr($name, 0, 3) }}</span>
                </label>
            @endforeach
        </div>
        <span class="form-help" data-days-help>Tick every day this class meets at the same time and room.</span>
    </div>

    <div class="form-row">
        <div class="form-group">
            <label for="start_time">Start <span class="required">*</span></label>
            <input type="time" id="start_time" name="start_time" required>
        </div>
        <div class="form-group">
            <label for="end_time">End <span class="required">*</span></label>
            <input type="time" id="end_time" name="end_time" required>
        </div>
    </div>

    <div class="form-row">
        <div class="form-group">
            <label for="room_id">Room <span class="required">*</span></label>
            <select id="room_id" name="room_id" required>
                <option value="">Select room</option>
                @foreach($rooms->groupBy(fn ($room) => $room->floor->building->building_name ?? 'Other') as $buildingName => $buildingRooms)
                    <optgroup label="{{ $buildingName }}">
                        @foreach($buildingRooms as $room)
                            <option value="{{ $room->id }}">{{ $room->room_name }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </div>
        @if($faculties !== null)
            <div class="form-group">
                <label for="session_status">Status <span class="required">*</span></label>
                <select id="session_status" name="status" required>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
            </div>
        @endif
    </div>

    <div class="form-group">
        <label for="session_description">Notes</label>
        <textarea id="session_description" name="description" rows="2" maxlength="500"></textarea>
    </div>

    <div class="live-conflicts" data-live-conflicts role="status" aria-live="polite" hidden></div>

    <x-slot:actions>
        <button type="submit" name="another" value="1" class="btn btn-secondary" data-add-only>Save and add another</button>
    </x-slot:actions>

</x-record-dialog>

<datalist id="subject-codes">
    @foreach($subjects as $subject)
        <option value="{{ $subject->subject_code }}">{{ $subject->subject_name }}</option>
    @endforeach
</datalist>

<datalist id="section-names">
    @foreach($sections as $section)
        <option value="{{ $section->section_name }}"></option>
    @endforeach
</datalist>

<script type="application/json" data-subjects>@json($subjects->pluck('subject_name', 'subject_code'))</script>
