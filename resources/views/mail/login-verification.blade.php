<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Your ARD-UUTH sign-in code</title>
</head>
<body style="margin:0;padding:32px 12px;background:#f3f6f4;color:#18203b;font-family:Arial,Helvetica,sans-serif;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:620px;margin:0 auto;background:#ffffff;border:1px solid #dfe7e2;border-radius:16px;overflow:hidden;">
        <tr>
            <td style="padding:28px 32px;background:#004c3b;text-align:center;color:#ffffff;">
                <div style="font-size:23px;font-weight:800;letter-spacing:1px;">ARD-UUTH</div>
                <div style="margin-top:7px;font-size:13px;line-height:1.5;color:#e4f0e9;">Association of Resident Doctors<br>University of Uyo Teaching Hospital</div>
            </td>
        </tr>
        <tr>
            <td style="padding:36px 32px 28px;">
                <p style="margin:0 0 10px;color:#006844;font-size:12px;font-weight:800;letter-spacing:2px;">SECURE SIGN-IN</p>
                <h1 style="margin:0 0 18px;color:#004c3b;font-size:27px;line-height:1.2;">Your verification code</h1>
                <p style="margin:0 0 14px;font-size:16px;line-height:1.6;">Hello, Dr. {{ $user->first_name }}.</p>
                <p style="margin:0 0 20px;font-size:15px;line-height:1.7;color:#465650;">Enter this one-time code on the election portal to verify your sign-in:</p>
                <div style="margin:0 0 24px;padding:20px 12px;border:1px solid #c3e43b;border-radius:12px;background:#f7fbe9;text-align:center;color:#004c3b;font-size:32px;font-weight:800;letter-spacing:10px;">{{ $code }}</div>
                <div style="margin:0 0 20px;padding:15px 17px;border-left:4px solid #ff7a12;border-radius:8px;background:#f8faf2;color:#435249;font-size:14px;line-height:1.6;">
                    This code expires in <strong>{{ $expiresInMinutes }} minutes</strong> and can only be used once. Never share it with anyone.
                </div>
                <p style="margin:0;font-size:13px;line-height:1.6;color:#66716f;">If you did not try to sign in, you can ignore this message. Your account remains secure.</p>
            </td>
        </tr>
        <tr>
            <td style="padding:20px 24px;background:#f6f8f6;text-align:center;color:#66716f;font-size:12px;line-height:1.7;">
                <strong style="color:#004c3b;">ARD-UUTH Election Team</strong><br>
                Association of Resident Doctors · University of Uyo Teaching Hospital<br>
                © {{ date('Y') }} ARD-UUTH. All rights reserved.
            </td>
        </tr>
    </table>
</body>
</html>
