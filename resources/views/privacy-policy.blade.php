<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.site-head', ['pageTitle' => 'Privacy Policy', 'public' => true])
    <style>
        body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; line-height: 1.65; color: #1f2937; margin: 0; background: #fff; }
        main { max-width: 760px; margin: 0 auto; padding: 32px 20px 64px; }
        h1 { font-size: 1.9rem; margin-bottom: 4px; }
        h2 { font-size: 1.2rem; margin-top: 2rem; }
        a { color: var(--brand-primary, #0d6efd); }
        .muted { color: #6b7280; font-size: .9rem; }
    </style>
</head>
<body>
<main>
    @php($appName = $site->get('name'))
    <h1>Privacy Policy</h1>
    <p class="muted">Last updated: 18 December 2026</p>

    <p>This policy explains what personal information {{ $appName }} ("we", "us", "the app") collects, how it is used and the choices you have. {{ $appName }} helps savings groups, SACCOS and VICOBA record contributions, shares, loans, fines and share-outs. By using the website or mobile app you agree to this policy.</p>

    <h2>1. Information we collect</h2>
    <p><strong>Account information.</strong> Your name, phone number, password (stored only in hashed form), and, if you provide them, your email address, gender, date of birth and profile photo.</p>
    <p><strong>Group and financial records.</strong> Information that you or your group's leaders enter about a group: membership details (member number, join date, status, roles), contributions, share purchases and returns, loans, guarantors, repayments, fines, expenses, income and share-out calculations. Group leaders may also add members by name and phone number, including people who have not yet registered.</p>
    <p><strong>Verification and messages.</strong> One-time verification codes and the text messages (SMS) we send to your phone number, such as verification codes and group notifications.</p>
    <p><strong>Device and usage information.</strong> If you enable push notifications, a device notification token, the device platform and device name. We also keep sign-in times, session data and standard server logs (IP address, browser or app type, pages requested) for security and troubleshooting.</p>
    <p>We do not collect your precise location, contacts, call logs or SMS inbox, and the app does not process card or mobile-money payments. Recorded payments are bookkeeping entries made by your group.</p>

    <h2>2. How we use information</h2>
    <ul>
        <li>To create and secure your account, and verify your phone number.</li>
        <li>To provide group record-keeping, statements, reports and share-out calculations.</li>
        <li>To send verification codes, reminders and notifications (by SMS and push notification).</li>
        <li>To prevent fraud and abuse, maintain the service and fix errors.</li>
        <li>To respond to support requests and meet legal obligations.</li>
    </ul>
    <p>We do not sell your personal information and do not use it for advertising.</p>

    <h2>3. Who can see your information</h2>
    <p>Information about a group is visible to members of that group according to their role (for example, leaders and treasurers can see all member records, while ordinary members see their own records and group summaries). Platform administrators may access data when needed to operate or support the service.</p>

    <h2>4. Service providers</h2>
    <p>We share limited information with providers who help us operate the service: an SMS gateway (your phone number and message text) to deliver messages, push-notification services (your device token and notification text) to deliver alerts, and hosting and infrastructure providers that store the data. They may only use it to provide their service to us.</p>
    <p>We may also disclose information if required by law or to protect the rights, safety and security of users or the service.</p>

    <h2>5. Data retention</h2>
    <p>Financial records are kept while your group uses the app, because groups need a continuous and auditable history. Account information is kept while your account is active. You can delete your account yourself in the app or on the website (see <a href="{{ route('delete-account') }}">how to delete your account</a>). When you do, we delete or anonymise your personal information, except where records must be kept for legal reasons or because they form part of other members' group financial history.</p>

    <h2>6. Security</h2>
    <p>Passwords are hashed, data is transmitted over HTTPS, and access is restricted by role. No system is completely secure, so please keep your password private and sign out of shared devices.</p>

    <h2>7. Your rights and choices</h2>
    <p>You can view and update your profile in the app. You may ask us to access, correct or delete your personal information, or to delete your account, by contacting us below. You can disable push notifications in your device settings.</p>

    <h2>8. Children</h2>
    <p>{{ $appName }} is not directed to children under 13, and we do not knowingly collect their information. If you believe a child has provided us data, contact us and we will delete it.</p>

    <h2>9. Changes to this policy</h2>
    <p>We may update this policy from time to time. The date at the top shows the latest revision, and significant changes will be announced in the app or on this page.</p>

    <h2>10. Contact us</h2>
    <p>
        @if ($site->support_email)
            Email: <a href="mailto:{{ $site->support_email }}">{{ $site->support_email }}</a><br>
        @endif
        @if ($site->support_phone)
            Phone: {{ $site->support_phone }}<br>
        @endif
        @if ($site->address)
            Address: {{ $site->address }}
        @endif
    </p>
</main>
</body>
</html>
