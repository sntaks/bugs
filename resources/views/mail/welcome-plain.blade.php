{{ $appName }} — Tester Programme

Welcome, {{ $user->name }}.

Your email is confirmed and your tester account is ready.

Login email: {{ $user->email }}
Log in at: {{ $loginUrl }}

Set your password (link works for 60 minutes):
{{ $setPasswordUrl }}

After 60 minutes, use "Forgot password" on the login page.

We never send passwords by email. If you didn't expect this, contact your admin.

© {{ date('Y') }} {{ $appName }}
