<!doctype html>
<html><body style="margin:0;background:#f1f5f9;font-family:Segoe UI,Arial,sans-serif;color:#0f172a">
<table width="100%" cellpadding="0" cellspacing="0" style="padding:32px 12px"><tr><td align="center">
<table width="560" cellpadding="0" cellspacing="0" style="background:#fff;border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(15,23,42,.08)">
<tr><td style="background:linear-gradient(135deg,#0d9488,#0f766e);padding:22px 28px;color:#fff;font-size:16px;font-weight:600">{{ $brand ?? config('app.name') }}</td></tr>
<tr><td style="padding:28px">
<h1 style="margin:0 0 14px;font-size:20px">{{ $heading }}</h1>
@foreach ($lines as $line)<p style="margin:0 0 12px;line-height:1.6;color:#334155">{{ $line }}</p>@endforeach
@if ($actionUrl)
<p style="margin:22px 0"><a href="{{ $actionUrl }}" style="background:#0d9488;color:#fff;text-decoration:none;padding:12px 22px;border-radius:10px;font-weight:600;display:inline-block">{{ $actionText }}</a></p>
<p style="font-size:12px;color:#64748b;word-break:break-all">If the button does not work, open: {{ $actionUrl }}</p>
@endif
</td></tr>
<tr><td style="padding:16px 28px;background:#f8fafc;font-size:12px;color:#94a3b8">This is an automated message from {{ config('app.name') }}. Please do not reply.</td></tr>
</table></td></tr></table>
</body></html>
