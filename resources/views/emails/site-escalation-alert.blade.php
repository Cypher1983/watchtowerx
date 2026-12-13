@extends('emails.layouts.base')

@section('title', 'Unacknowledged outage — ' . $site->name)
@section('preheader', '⏫ ' . $site->name . ' has been down for ' . $minutes . ' minutes and nobody has acknowledged it.')

@section('status-banner')
<table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation">
    <tr>
        <td style="background-color:#422d32; border-bottom:1px solid #583235; padding:22px 32px;">
            <h1 style="margin:0; font-size:19px; font-weight:700; color:#ffa198; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif; line-height:1.3;">
                Outage not acknowledged
            </h1>
            <p style="margin:4px 0 0; font-size:13px; color:#768390; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                You are on call
            </p>
        </td>
    </tr>
</table>
@endsection

@section('content')
<table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation" style="margin:0;">
    <tr>
        <td style="background-color:#372b31; border:1px solid #6d3637; color:#ffa198; border-radius:6px; padding:14px 18px; font-size:14px; line-height:1.6; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
            <strong style="color:#e6edf3;">{{ $site->name }}</strong> has been down for {{ $minutes }} minutes and nobody has acknowledged it yet.
        </td>
    </tr>
</table>
<br />

<p style="color:#adbac7; font-size:14px; line-height:1.7; margin:0 0 16px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
    URL: <span style="color:#e6edf3;">{{ $site->url }}</span><br />
    Down since: <span style="color:#e6edf3;">{{ $downSince }}</span>
</p>

<p style="margin:0; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
    <a href="{{ $siteUrl }}" style="display:inline-block; background-color:#238636; color:#ffffff; text-decoration:none; border-radius:6px; padding:10px 18px; font-size:14px; font-weight:600;">Open the site and acknowledge</a>
</p>
@endsection

@section('footer-extra')
<p style="color:#768390; font-size:11px; line-height:1.7; margin:0 0 3px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
    Sent to the people on call. Turn it off under Profile › On call.
</p>
@endsection
