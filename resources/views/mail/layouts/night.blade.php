{{-- Night table email layout (kadi palette). Inline styles only: email clients drop <style> and classes. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="color-scheme" content="dark" />
    <title>@yield('title')</title>
</head>
<body style="margin:0;padding:0;background-color:#0e0d0b;font-family:'Outfit','Segoe UI',Helvetica,Arial,sans-serif;color:#f4f1ea;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#0e0d0b;padding:40px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;">
                    <tr>
                        <td align="center" style="padding:0 0 24px;">
                            <p style="margin:0;font-family:'Cinzel',Georgia,serif;font-size:24px;font-weight:800;letter-spacing:0.12em;color:#f8c038;">KADI KINGS</p>
                            <p style="margin:6px 0 0;font-size:11px;letter-spacing:0.28em;text-transform:uppercase;color:#a8a191;">Tester Programme</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color:#17150f;border:1px solid rgba(248,192,56,0.26);border-radius:20px;padding:36px 32px;">
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:24px 16px 0;font-size:12px;line-height:1.6;color:#a8a191;">
                            @yield('footer')
                            <p style="margin:12px 0 0;">&copy; {{ date('Y') }} {{ $appName }}</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
