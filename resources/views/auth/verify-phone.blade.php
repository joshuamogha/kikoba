@extends('auth.layout')

@section('title', 'Verify phone')
@section('welcome_title', 'One last step')
@section('welcome_text', 'Enter the code we sent by SMS to unlock your dashboard.')

@section('content')
    <h2>Verify your phone number.</h2>
    <p>We text a 6-digit code to <strong>{{ auth()->user()->phone_number }}</strong>. It is valid for {{ \App\Models\UserManagement\PhoneVerificationCode::LIFETIME }} minutes.</p>

    @if (session('status'))
        <div class="sign-in-status">{{ session('status') }}</div>
    @endif

    @if ($sendError)
        <div class="alert alert-warning small">{{ $sendError }} Press <strong>Send a new code</strong> below.</div>
    @endif

    <form method="POST" action="{{ route('phone.verification.verify') }}">
        @csrf
        <x-auth.field name="code" label="Verification code" autocomplete="one-time-code" autofocus />

        <button type="submit" class="btn btn-primary">Verify <span aria-hidden="true">↗</span></button>
    </form>

    <form method="POST" action="{{ route('phone.verification.resend') }}" class="mt-3">
        @csrf
        <button type="submit" class="btn btn-link p-0 small fw-semibold">Send a new code</button>
    </form>

    <details class="mt-3">
        <summary class="small fw-semibold">Wrong number?</summary>
        <form method="POST" action="{{ route('phone.verification.number') }}" class="mt-2">
            @csrf
            <x-auth.field name="phone_number" label="Phone number" type="tel" autocomplete="tel" :value="auth()->user()->phone_number" />
            <button type="submit" class="btn btn-outline-secondary btn-sm">Change number and send code</button>
        </form>
    </details>

    @if (! auth()->user()->hasVerifiedEmail())
        <div class="alert alert-info mt-4 mb-0">
            <strong>Add an email address.</strong> It helps you recover a forgotten password.
            <form method="POST" action="{{ route('profile.email.update') }}" class="mt-2">
                @csrf
                <x-auth.field name="email" label="Email address" type="email" autocomplete="email" :value="auth()->user()->email" :required="false" />
                <button type="submit" class="btn btn-outline-primary btn-sm">Save email</button>
            </form>
        </div>
    @endif

    <form method="POST" action="{{ route('logout') }}" class="sign-in-links">
        @csrf
        <button type="submit" class="btn btn-link p-0 small fw-semibold">Sign out</button>
    </form>
@endsection
