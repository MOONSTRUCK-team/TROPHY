@props(['title', 'message' => null])
@php($websiteUrl = rtrim((string) config('app.url'), '/'))
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="referrer" content="no-referrer"><title>{{ $title }} — TROPHY</title></head>
<body style="margin:0;padding:24px 12px;background-color:#f4f5f7;color:#222222;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.6;">
    <table role="presentation" style="width:100%;border-collapse:collapse;"><tr><td align="center">
        <table role="presentation" style="width:100%;max-width:600px;border-collapse:collapse;background-color:#ffffff;border-top:4px solid #cb00cb;">
            <tr><td style="padding:32px 32px 24px;">
                <p style="margin:0 0 12px;font-size:14px;font-weight:bold;letter-spacing:2px;">TROPHY</p>
                <h1 style="margin:0 0 24px;font-size:24px;line-height:1.3;color:#1e0e00;">{{ $title }}</h1>
                {{ $slot }}
            </td></tr>
            <tr><td style="padding:24px 32px 32px;border-top:1px solid #e4e4e7;">
                <p style="margin:0 0 12px;">Kind regards,<br><strong>The TROPHY Team</strong></p>
                <a href="{{ $websiteUrl }}" style="color:#7e147e;"><img src="{{ $message ? $message->embed(public_path('images/trophy-logo-email.png')) : $websiteUrl.'/images/trophy-logo-email.png' }}" width="160" height="92" alt="TROPHY logo" style="display:block;width:160px;height:92px;border:0;margin:0 0 12px;"></a>
                <p style="margin:0 0 12px;font-size:14px;line-height:1.6;"><strong>TROPHY Platform</strong><br>
                    {{ config('contact.name') }}<br>
                    {{ config('contact.institution') }}<br>
                    {{ config('contact.address') }}<br>
                    <a href="tel:{{ config('contact.phone_link') }}" style="color:#7e147e;">{{ config('contact.phone') }}</a><br>
                    <a href="mailto:{{ config('contact.email') }}" style="color:#7e147e;">{{ config('contact.email') }}</a><br>
                    <a href="{{ $websiteUrl }}" style="color:#7e147e;">{{ $websiteUrl }}</a>
                </p>
                <p style="margin:0;font-size:12px;color:#555555;">This is an automated message from TROPHY. For help, contact {{ config('contact.email') }}.</p>
            </td></tr>
        </table>
    </td></tr></table>
</body>
</html>
