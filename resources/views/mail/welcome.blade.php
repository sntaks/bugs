@extends('mail.layouts.night')

@section('title', 'Welcome to '.$appName)

@section('content')
    <h1 style="margin:0 0 16px;font-family:'Cinzel',Georgia,serif;font-size:22px;color:#f4f1ea;">Welcome, {{ $user->name }}</h1>
    <p style="margin:0 0 20px;font-size:15px;line-height:1.6;color:#cfc8b6;">
        Your email is confirmed and your tester account is ready. Set your password, then log in to start testing Kadi Kings games and reporting bugs.
    </p>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 24px;background-color:#211e17;border:1px solid rgba(248,192,56,0.13);border-radius:14px;">
        <tr>
            <td style="padding:16px 20px;font-size:14px;line-height:1.8;color:#cfc8b6;">
                <span style="color:#a8a191;">Login email</span><br>
                <strong style="color:#f4f1ea;">{{ $user->email }}</strong><br>
                <span style="color:#a8a191;">Log in at</span><br>
                <a href="{{ $loginUrl }}" style="color:#f8c038;">{{ $loginUrl }}</a>
            </td>
        </tr>
    </table>
    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 24px;">
        <tr>
            <td style="border-radius:12px;background-color:#f8c038;">
                <a href="{{ $setPasswordUrl }}" style="display:inline-block;padding:14px 28px;font-size:15px;font-weight:700;color:#1e1503;text-decoration:none;">Set my password</a>
            </td>
        </tr>
    </table>
    <p style="margin:0 0 8px;font-size:13px;line-height:1.6;color:#a8a191;">The set-password link works for 60 minutes. After that, use "Forgot password" on the login page.</p>
    <p style="margin:0;font-size:12px;line-height:1.6;color:#a8a191;word-break:break-all;">Button not working? Paste this into your browser:<br><a href="{{ $setPasswordUrl }}" style="color:#f8c038;">{{ $setPasswordUrl }}</a></p>
@endsection

@section('footer')
    <p style="margin:0;">We never send passwords by email. If you didn't expect this, contact your admin.</p>
@endsection
