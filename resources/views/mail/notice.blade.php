<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>
<body style="margin:0;padding:24px 12px;background:#f2f2f3;color:#101010;font:16px/1.55 -apple-system,'Segoe UI',Roboto,Arial,sans-serif">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:16px">
<tr><td style="padding:28px 28px 8px"><p style="margin:0 0 6px;font-size:21px;line-height:1.3;font-weight:700">{{ $heading }}</p><p style="margin:0;color:#3a3641">{{ $hello }}</p></td></tr>
@foreach ($items as $i)
<tr><td style="padding:14px 28px 0"><p style="margin:0;font-weight:600">@if (! empty($i['url']))<a href="{{ $i['url'] }}" style="color:#14305e">{{ $i['title'] }}</a>@else{{ $i['title'] }}@endif</p>@if (! empty($i['body']))<p style="margin:2px 0 0;color:#3a3641;font-size:15px">{!! nl2br(e($i['body'])) !!}</p>@endif</td></tr>
@endforeach
<tr><td style="padding:20px 28px 28px">@if ($footnote)<p style="margin:0 0 14px;color:#3a3641;font-size:15px">{{ $footnote }}</p>@endif<a href="{{ url($forClient ? 'portal' : '/') }}" style="display:inline-block;padding:11px 20px;border-radius:999px;background:#14305e;color:#ffffff;font-weight:600;text-decoration:none">Open Meriity Teams</a></td></tr>
</table>
<p style="max-width:560px;margin:14px auto 0;color:#5a5664;font-size:13px">You can turn these emails off under your account in Meriity Teams.</p>
</td></tr></table>
</body></html>
