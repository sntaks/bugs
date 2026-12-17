{{ $appName }} — Tester Programme

Hi {{ $user->name }},

An admin has created your {{ $appName }} tester account. Confirm this is your email address and we will send you a welcome email with a link to set your password:

{{ $verificationUrl }}

This link works for 60 minutes. If it expires, ask your admin to send a new one.

You are receiving this because an admin added this address to {{ $appName }}. If that wasn't expected, ignore this email.

© {{ date('Y') }} {{ $appName }}
