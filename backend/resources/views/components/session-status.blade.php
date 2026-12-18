{{-- Shows Fortify's flash status. Known keys get a readable message; other statuses are already sentences. --}}
@php
    $messages = [
        'verification-link-sent' => 'A new verification link has been sent to your email address.',
        'password-updated' => 'Your password has been changed.',
        'two-factor-authentication-enabled' => 'Scan the QR code with your authenticator app, then enter the 6-digit code to finish.',
        'two-factor-authentication-confirmed' => 'Two-factor authentication is on.',
        'two-factor-authentication-disabled' => 'Two-factor authentication is off.',
        'recovery-codes-generated' => 'New recovery codes created. The old ones no longer work.',
    ];
    $status = session('status');
@endphp
@if ($status)
    <div {{ $attributes->class('alert alert-success') }} role="status">{{ $messages[$status] ?? $status }}</div>
@endif
