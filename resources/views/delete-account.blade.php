<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.site-head', ['pageTitle' => 'Delete your account', 'public' => true])
    <style>
        body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; line-height: 1.65; color: #1f2937; margin: 0; background: #fff; }
        main { max-width: 760px; margin: 0 auto; padding: 32px 20px 64px; }
        a { color: var(--brand-primary, #0d6efd); }
    </style>
</head>
<body>
<main>
    <h1>Delete your {{ $site->get('name') }} account</h1>
    <h2>In the app</h2>
    <ol>
        <li>Open the app and go to <strong>Profile</strong>.</li>
        <li>Choose <strong>Delete account</strong>, enter your password and confirm.</li>
    </ol>
    <h2>On the website</h2>
    <p><a href="{{ route('login') }}">Sign in</a>, open <a href="{{ route('profile.show') }}">Profile</a>, and use <strong>Delete account</strong> at the bottom of the page.</p>
    <h2>What is deleted</h2>
    <p>Your name, phone number, email address, gender, date of birth, profile photo, sign-in sessions, notification tokens and SMS history are deleted or anonymised, and you leave all your groups.</p>
    <h2>What is kept</h2>
    <p>Your group's financial records (contributions, shares, loans, fines and share-outs) are kept so other members' statements stay correct, but they are shown as "Deleted member" and no longer identify you.</p>
    <h2>Before you delete</h2>
    <p>You must first repay any loan you still owe your group. An account cannot be recovered once deleted.</p>
    <h2>Cannot sign in?</h2>
    <p>Contact us
        @if ($site->support_email) at <a href="mailto:{{ $site->support_email }}">{{ $site->support_email }}</a>@endif
        from the phone number or email on your account and we will delete it for you.</p>
</main>
</body>
</html>
