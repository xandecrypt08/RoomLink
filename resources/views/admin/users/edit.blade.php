@extends('layouts.admin')

@section('title', 'Edit User Account')

@section('content')

<div class="page-header">

    <div>

        <span class="page-eyebrow">SYSTEM</span>

        <h1>Edit {{ $user->full_name }}</h1>

        <p>
            Update account details, reset the password, or change the account status.
        </p>

    </div>

    <a
        href="{{ route('users.index', ['role' => $user->role]) }}"
        class="btn-secondary"
    >
        ← Back to User Accounts
    </a>

</div>


@if(session('success'))

    <div class="alert-success">
        {{ session('success') }}
    </div>

@endif


<div class="content-card form-card">

    <form
        method="POST"
        action="{{ route('users.update', $user) }}"
    >

        @csrf
        @method('PUT')

        @include('admin.users.partials.fields')


        <div class="form-actions">

            <a
                href="{{ route('users.index', ['role' => $user->role]) }}"
                class="btn-secondary"
            >
                Cancel
            </a>

            <button
                type="submit"
                class="btn-primary"
            >
                Save Changes
            </button>

        </div>

    </form>

</div>


<div class="content-card form-card">

    <div class="form-card-header">
        <div>
            <h2>Reset Password</h2>
            <p>
                For someone who forgot theirs. Leave the boxes empty to reset it to their last name,
                <strong>{{ $user->last_name }}</strong>, or type a different one.
            </p>
        </div>
    </div>

    <form
        method="POST"
        action="{{ route('users.password', $user) }}"
    >

        @csrf
        @method('PATCH')

        <div class="form-row">

            <div class="form-group">

                <label for="new_password">
                    New Password
                </label>

                <input
                    type="password"
                    id="new_password"
                    name="password"
                    autocomplete="new-password"
                    placeholder="Their last name"
                >

                <span class="form-help">
                    Optional. At least 8 characters.
                </span>

                @error('password')
                    <span class="form-error">
                        {{ $message }}
                    </span>
                @enderror

            </div>


            <div class="form-group">

                <label for="new_password_confirmation">
                    Confirm New Password
                </label>

                <input
                    type="password"
                    id="new_password_confirmation"
                    name="password_confirmation"
                    autocomplete="new-password"
                >

            </div>

        </div>


        <div class="form-actions">

            <button
                type="submit"
                class="btn-primary"
                onclick="return confirm('Reset this user\'s password?');"
            >
                Reset Password
            </button>

        </div>

    </form>

</div>

@endsection
