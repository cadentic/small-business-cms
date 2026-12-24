<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }}</title>
</head>
<body style="margin:0;padding:24px;background:#f3f6fb;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:8px;">
        <tr><td style="padding:20px 24px;border-bottom:4px solid #1976d2;font-size:18px;font-weight:bold;">{{ config('app.name') }}</td></tr>
        <tr><td style="padding:24px;">
            <h1 style="font-size:20px;margin:0 0 16px;">{{ $title }}</h1>
            @foreach ($lines as $line)
                <p style="margin:0 0 12px;line-height:1.6;white-space:pre-line;">{{ $line }}</p>
            @endforeach
            @if ($actionUrl)
                <p style="margin:24px 0 0;"><a href="{{ $actionUrl }}" style="background:#1976d2;color:#ffffff;padding:12px 20px;border-radius:6px;text-decoration:none;display:inline-block;">{{ $actionText ?? 'Open' }}</a></p>
            @endif
        </td></tr>
        <tr><td style="padding:16px 24px;font-size:12px;color:#6b7280;">This message was sent by {{ config('app.name') }}.</td></tr>
    </table>
</body>
</html>
