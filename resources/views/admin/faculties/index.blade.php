@extends('layouts.admin')

@section('title', 'Faculty Management')

@section('content')

<div data-faculty-page>

<div class="page-header">

    <div>

        <span class="page-eyebrow">ACADEMIC DATA</span>

        <h1>Faculty Management</h1>

        <p>
            Faculty members by college and unit.
        </p>

    </div>

    <a
        href="{{ route('faculties.create') }}"
        class="btn-primary"
    >
        + Add Faculty
    </a>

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


<div class="content-card">

    <div class="table-toolbar">

        <div>

            <h2>Faculty</h2>

            <span class="table-count" data-faculty-count data-total="{{ $total }}">
                {{ $total }} registered faculty member{{ $total != 1 ? 's' : '' }}
            </span>

        </div>


        <div class="table-search">

            <select aria-label="Go to a unit" data-faculty-unit-jump>
                <option value="">Go to unit...</option>
                @foreach($colleges as $section)
                    <optgroup label="{{ $section['college']->college_code }}">
                        @foreach($section['units'] as $unit)
                            <option value="unit-{{ $unit['department']->id }}">{{ $unit['department']->department_name }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
                @if($unassigned->isNotEmpty())
                    <option value="unit-none">Not in a unit yet</option>
                @endif
            </select>

            <input
                type="search"
                value="{{ $search }}"
                placeholder="Search faculty..."
                aria-label="Search faculty"
                data-faculty-search
            >

        </div>

    </div>


    @if($total === 0 && $colleges->isEmpty())

        <div class="empty-state">
            <div class="empty-state-icon">
                <x-icon name="user" />
            </div>
            <h3>No faculty members found</h3>
            <p>
                Add faculty members to use them in classroom schedules.
            </p>
            <a
                href="{{ route('faculties.create') }}"
                class="btn-primary"
            >
                + Add Faculty
            </a>
        </div>

    @else

        <div class="table-responsive">

            <table class="roomlink-table">

                <thead>
                    <tr>
                        <th>Faculty</th>
                        <th>Employee ID</th>
                        <th>Class Sessions</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                @foreach($colleges as $section)

                    @php($members = $section['units']->sum(fn ($unit) => $unit['faculties']->count()))

                    <tbody class="faculty-college" data-faculty-college="{{ $section['college']->id }}">
                        <tr class="faculty-college-heading">
                            <th colspan="4" scope="rowgroup">
                                <span class="program-tag">{{ $section['college']->college_code }}</span>
                                {{ $section['college']->college_name }}
                                <span class="table-secondary">
                                    {{ $members }} {{ Str::plural('member', $members) }}
                                </span>
                            </th>
                        </tr>
                    </tbody>

                    @foreach($section['units'] as $unit)

                        @if($unit['department']->department_group && $unit['department']->department_group !== ($section['units'][$loop->index - 1]['department']->department_group ?? null))
                            <tbody data-faculty-group="{{ $unit['department']->department_group }}" data-college="{{ $section['college']->id }}">
                                <tr class="faculty-group-heading">
                                    <th colspan="4" scope="rowgroup">{{ $unit['department']->department_group }}</th>
                                </tr>
                            </tbody>
                        @endif

                        @include('admin.faculties.partials.unit', [
                            'id' => 'unit-'.$unit['department']->id,
                            'collegeId' => $section['college']->id,
                            'group' => $unit['department']->department_group,
                            'title' => $unit['department']->department_name,
                            'faculties' => $unit['faculties'],
                            'addUrl' => route('faculties.create', ['department_id' => $unit['department']->id]),
                        ])

                    @endforeach

                @endforeach

                @if($unassigned->isNotEmpty())

                    @include('admin.faculties.partials.unit', [
                        'id' => 'unit-none',
                        'collegeId' => null,
                        'group' => null,
                        'title' => 'Not in a unit yet',
                        'faculties' => $unassigned,
                        'addUrl' => null,
                    ])

                @endif

            </table>

        </div>

        <div class="small-empty-state" data-no-results hidden>
            <strong>Nothing matches your search</strong>
            <span>Try another name, employee ID, email or unit.</span>
        </div>

    @endif

</div>

</div>

@endsection

@push('scripts')
<script src="{{ \App\Support\Asset::url('js/faculties.js') }}"></script>
@endpush
