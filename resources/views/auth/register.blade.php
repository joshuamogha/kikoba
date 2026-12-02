@extends('auth.layout')

@section('title', 'Create account')
@section('welcome_title', 'Join your community')
@section('shell_class', 'is-wide')
@section('welcome_text', 'Create an account to manage your savings, contributions and loans in one place.')

@section('content')
    <h2>Create your account.</h2>
    <p>Fill in your details to get started. We will text a 6-digit code to your phone number to verify it. Fields marked <span class="text-danger">*</span> are required.</p>

    <form method="POST" action="{{ route('register') }}">
        @csrf
        <div class="sign-in-grid">
            <x-auth.field name="name" label="Full name" autocomplete="name" autofocus />
            <x-auth.field name="phone_number" label="Phone number" type="tel" autocomplete="tel" hint="A Tanzanian mobile number, for example 0712 345 678. It is also how you sign in." />
            <x-auth.field name="email" label="Email address" type="email" autocomplete="email" :required="false" :wide="true" hint="An email address lets you recover a forgotten password." />
            <x-auth.field name="password" label="Password" type="password" autocomplete="new-password" />
            <x-auth.field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" />
        </div>

        <button type="submit" class="btn btn-primary">Create account <span aria-hidden="true">↗</span></button>
    </form>

    <div class="sign-in-links">
        <span>Already have an account? <a href="{{ route('login') }}">Sign in</a></span>
    </div>
@endsection
