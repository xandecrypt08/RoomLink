@extends('layouts.auth')

@section('title', 'Login | RoomLink')

@section('content')

<div class="login-page">

    <div class="login-background">
        <div class="login-circle circle-one"></div>
        <div class="login-circle circle-two"></div>
        <div class="login-grid"></div>
    </div>

    <div class="login-card">

        {{-- Brand --}}
        <div class="login-brand">

            <img src="{{ \App\Support\Asset::url('images/logo.svg') }}" alt="" class="brand-mark">

            <div>
                <h1>RoomLink</h1>
                <p>Smart Spaces. Seamless Classes.</p>
            </div>

        </div>

        {{-- Heading: phones are for faculty and students, computers for administrators and faculty --}}
        <div class="login-heading">
            @if($isPhone)
                <span class="login-eyebrow">FACULTY &amp; STUDENTS</span>

                <h2>Welcome back.</h2>

                <p>
                    Sign in to scan room QR codes, start your classes,
                    and find free classrooms and faculty.
                </p>
            @else
                <span class="login-eyebrow">ADMINISTRATORS &amp; FACULTY</span>

                <h2>Welcome back.</h2>

                <p>
                    Sign in to manage campuses, rooms, schedules,
                    and classroom sessions.
                </p>
            @endif
        </div>

        {{-- Error Message --}}
        @if ($errors->any())

            <div class="login-alert">

                <div class="alert-symbol">!</div>

                <div>
                    <strong>Login failed</strong>
                    <p>{{ $errors->first() }}</p>
                </div>

            </div>

        @endif

        {{-- Login Form --}}
        <form
            method="POST"
            action="{{ route('login.submit') }}"
            class="login-form"
        >

            @csrf

            {{-- Email --}}
            <div class="login-field">

                <label for="email">
                    Email Address
                </label>

                <div class="input-wrapper">

                    <span class="input-icon">
                        @
                    </span>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="{{ old('email') }}"
                        placeholder="Enter your email"
                        autocomplete="email"
                        required
                        autofocus
                    >

                </div>

            </div>


            {{-- Password --}}
            <div class="login-field">

                <div class="field-label-row">

                    <label for="password">
                        Password
                    </label>

                </div>

                <div class="input-wrapper">

                    <span class="input-icon">
                        •
                    </span>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >

                    <button
                        type="button"
                        class="password-toggle"
                        id="passwordToggle"
                    >
                        Show
                    </button>

                </div>

            </div>


            {{-- Remember Me --}}
            <div class="login-options">

                <label class="remember-option">

                    <input
                        type="checkbox"
                        name="remember"
                        value="1"
                    >

                    <span>
                        Remember me
                    </span>

                </label>

                <button type="button" class="forgot-link" data-forgot-open aria-haspopup="dialog">
                    Forgot password?
                </button>

            </div>


            {{-- Submit --}}
            <button
                type="submit"
                class="login-button"
            >

                <span>
                    Sign In
                </span>

                <span class="button-arrow">
                    →
                </span>

            </button>

        </form>


        {{-- Forgot password: passwords are reset in person --}}
        <dialog class="forgot-dialog" data-forgot-dialog aria-labelledby="forgot-title">

            <h2 id="forgot-title">Forgot your password?</h2>

            <p>
                Please visit the <strong>IT Support Office</strong> and bring your school ID.
                Staff there will check that it's you and reset your password.
            </p>

            <ul>
                <li>Your password will be reset to your <strong>last name</strong>, written exactly as on your account, with the same capitals and spaces (for example <strong>Dela Cruz</strong>).</li>
                <li>Sign in with it, then set a new password in <strong>My Profile</strong>.</li>
                <li>Never share your password. RoomLink staff will never ask for it.</li>
            </ul>

            <form method="dialog">
                <button type="submit" class="login-button forgot-close">Got it</button>
            </form>

        </dialog>


        <p class="login-device-note">
            @if($isPhone)
                Administrators: please sign in from a computer.
            @else
                Faculty and students can also sign in on their phones.
            @endif
        </p>

        {{-- Footer --}}
        <div class="login-footer">

            <div class="footer-line"></div>

            <p>
                QR Code-Based Smart Classroom Utilization
                <br>
                and Faculty Locator System
            </p>

            <span>
                Leyte Normal University
            </span>

        </div>

    </div>

</div>

@endsection


@push('scripts')

<script>

    const passwordInput =
        document.getElementById('password');

    const passwordToggle =
        document.getElementById('passwordToggle');


    if (passwordInput && passwordToggle) {

        passwordToggle.addEventListener('click', function () {

            const isPassword =
                passwordInput.type === 'password';

            passwordInput.type =
                isPassword ? 'text' : 'password';

            passwordToggle.textContent =
                isPassword ? 'Hide' : 'Show';

        });

    }


    /* Forgot password pop-up. */
    const forgotDialog = document.querySelector('[data-forgot-dialog]');
    const forgotOpen = document.querySelector('[data-forgot-open]');

    if (forgotDialog && forgotOpen && typeof forgotDialog.showModal === 'function') {
        forgotOpen.addEventListener('click', function () {
            forgotDialog.showModal();
        });

        // Clicking outside the box closes it.
        forgotDialog.addEventListener('click', function (event) {
            if (event.target === forgotDialog) {
                forgotDialog.close();
            }
        });
    }

</script>

@endpush