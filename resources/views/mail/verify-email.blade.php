@extends('mail.layouts.night')

@section('title', 'Confirm your email — '.$appName)

@section('content')
    <h1 style="margin:0 0 16px;font-family:'Cinzel',Georgia,serif;font-size:22px;color:#f4f1ea;">Confirm your email</h1>
    <p style="margin:0 0 12px;font-size:15px;line-height:1.6;color:#cfc8b6;">Hi {{ $user->name }},</p>
    <p style="margin:0 0 24px;font-size:15px;line-height:1.6;color:#cfc8b6;">
        An admin has created your {{ $appName }} tester account. Confirm this is your email address and we will send you a welcome email with a link to set your password.
    </p>
    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 24px;">
        <tr>
            <td style="border-radius:12px;background-color:#f8c038;">
                <a href="{{ $verificationUrl }}" style="display:inline-block;padding:14px 28px;font-size:15px;font-weight:700;color:#1e1503;text-decoration:none;">Confirm my email</a>
            </td>
        </tr>
    </table>
    <p style="margin:0 0 8px;font-size:13px;line-height:1.6;color:#a8a191;">This link works for 60 minutes. If it expires, ask your admin to send a new one.</p>
    <p style="margin:0;font-size:12px;line-height:1.6;color:#a8a191;word-break:break-all;">Button not working? Paste this into your browser:<br><a href="{{ $verificationUrl }}" style="color:#f8c038;">{{ $verificationUrl }}</a></p>
@endsection

@section('footer')
    <p style="margin:0;">You are receiving this because an admin added this address to {{ $appName }}. If that wasn't expected, ignore this email.</p>
@endsection
