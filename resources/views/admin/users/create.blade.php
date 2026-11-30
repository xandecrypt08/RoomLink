@extends('layouts.admin')

@section('title', 'Add User Account')

@section('content')

<div class="page-header">

    <div>

        <span class="page-eyebrow">SYSTEM</span>

        <h1>Add User Account</h1>

        <p>
            Create a login account for an administrator, faculty member, or student.
        </p>

    </div>

    <a
        href="{{ route('users.index', ['role' => $role]) }}"
        class="btn-secondary"
    >
        ← Back to User Accounts
    </a>

</div>


<div class="content-card form-card">

    <form
        method="POST"
        action="{{ route('users.store') }}"
    >

        @csrf

        @include('admin.users.partials.fields')


        <div class="alert alert-info">
            Their first password is their <strong>last name</strong>, exactly as typed above, with the same capitals and
            spaces (for example <strong>Dela Cruz</strong>). They can change it in My Profile.
        </div>


        <div class="form-actions">

            <a
                href="{{ route('users.index', ['role' => $role]) }}"
                class="btn-secondary"
            >
                Cancel
            </a>

            <button
                type="submit"
                class="btn-primary"
            >
                Create Account
            </button>

        </div>

    </form>

</div>

@endsection
