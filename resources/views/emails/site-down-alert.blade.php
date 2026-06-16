@extends('emails.layouts.base')

@section('title', 'Site Down Alert — ' . $site->name)
@section('preheader', '🔴 ' . $site->name . ' is offline — immediate attention may be required.')

@section('status-banner')
<table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation">
    <tr>
        <td style="background-color:#422d32; border-bottom:1px solid #583235; padding:22px 32px;">
            <table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation">
                <tr>
                    <td valign="middle">
                        <h1 style="margin:0; font-size:19px; font-weight:700; color:#ffa198; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif; line-height:1.3;">
                            Site Offline Detected
                        </h1>
                        <p style="margin:4px 0 0; font-size:13px; color:#768390; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                            {{ $site->name }} is not responding
                        </p>
                    </td>
                    <td valign="middle" align="right" width="80">
                        <span style="display:inline-block; background-color:#492f33; color:#ffa198; border:1px solid #783839; border-radius:12px; padding:4px 12px; font-size:11px; font-weight:700; letter-spacing:0.5px; text-transform:uppercase; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                            OFFLINE
                        </span>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
@endsection

@section('content')
{{-- Callout --}}
<table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation" style="margin:0;">
    <tr>
        <td style="background-color:#372b31; border:1px solid #6d3637; color:#ffa198; border-radius:6px; padding:14px 18px; font-size:14px; line-height:1.6; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
            <strong style="color:#ff7b72;">Alert:</strong>
            The monitored site <strong style="color:#e6edf3;">{{ $site->name }}</strong> appears to be offline and is not responding to health checks.
        </td>
    </tr>
</table>
<br />

{{-- Site Details Card --}}
<table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation" style="margin:0 0 20px; border:1px solid #30363d; border-radius:6px; border-collapse:separate;">
    <tr>
        <td style="background-color:#161b22; padding:10px 16px; border-bottom:1px solid #30363d; border-radius:6px 6px 0 0;">
            <h3 style="margin:0; font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:0.6px; color:#8b949e; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                Site Details
            </h3>
        </td>
    </tr>
    <tr>
        <td style="background-color:#2a3037; padding:0; border-radius:0 0 6px 6px;">
            <table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation">
                <tr>
                    <td style="padding:10px 16px; border-bottom:1px solid #30363d;">
                        <span style="display:inline-block; min-width:150px; color:#768390; font-size:12px; font-weight:500; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">Site Name</span>
                        <span style="color:#e6edf3; font-size:14px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">{{ $site->name }}</span>
                    </td>
                </tr>
                <tr>
                    <td style="padding:10px 16px; border-bottom:1px solid #30363d;">
                        <span style="display:inline-block; min-width:150px; color:#768390; font-size:12px; font-weight:500; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">URL</span>
                        <span style="color:#79c0ff; font-size:14px; word-break:break-all; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">{{ $site->url }}</span>
                    </td>
                </tr>
                <tr>
                    <td style="padding:10px 16px; border-bottom:1px solid #30363d;">
                        <span style="display:inline-block; min-width:150px; color:#768390; font-size:12px; font-weight:500; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">First Detected Down</span>
                        <span style="color:#e6edf3; font-size:14px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">{{ $downtime }}</span>
                    </td>
                </tr>
                <tr>
                    <td style="padding:10px 16px; border-bottom:1px solid #30363d;">
                        <span style="display:inline-block; min-width:150px; color:#768390; font-size:12px; font-weight:500; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">Last Checked</span>
                        <span style="color:#e6edf3; font-size:14px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">{{ $site->last_checked_at->format('Y-m-d H:i:s T') }}</span>
                    </td>
                </tr>
                <tr>
                    <td style="padding:10px 16px;">
                        <span style="display:inline-block; min-width:150px; color:#768390; font-size:12px; font-weight:500; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">Consecutive Failures</span>
                        <span style="display:inline-block; background-color:#492f33; color:#ffa198; border:1px solid #783839; border-radius:12px; padding:2px 10px; font-size:12px; font-weight:700; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                            {{ $site->consecutive_failures }}
                        </span>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>

{{-- Error Details Card --}}
@if($errorCode || $errorType || $errorMessage)
<table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation" style="margin:0 0 20px; border:1px solid #583235; border-radius:6px; border-collapse:separate;">
    <tr>
        <td style="background-color:#3a3338; padding:10px 16px; border-bottom:1px solid #43262a; border-radius:6px 6px 0 0;">
            <h3 style="margin:0; font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:0.6px; color:#ffa198; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                Error Details
            </h3>
        </td>
    </tr>
    <tr>
        <td style="background-color:#2a3037; padding:0; border-radius:0 0 6px 6px;">
            <table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation">
                @if($errorCode)
                <tr>
                    <td style="padding:10px 16px; border-bottom:1px solid #30363d;">
                        <span style="display:inline-block; min-width:150px; color:#768390; font-size:12px; font-weight:500; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">Error Code</span>
                        <span style="display:inline-block; background-color:#3c2c31; color:#ffa198; border:1px solid #623436; border-radius:4px; padding:1px 8px; font-size:12px; font-weight:700; font-family:'SFMono-Regular',Consolas,'Liberation Mono',Menlo,monospace;">{{ $errorCode }}</span>
                    </td>
                </tr>
                @endif
                @if($errorType)
                <tr>
                    <td style="padding:10px 16px; border-bottom:{{ $errorMessage ? '1px solid #30363d' : 'none' }};">
                        <span style="display:inline-block; min-width:150px; color:#768390; font-size:12px; font-weight:500; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">Error Type</span>
                        <span style="color:#e6edf3; font-size:14px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">{{ $errorType }}</span>
                    </td>
                </tr>
                @endif
                @if($errorMessage)
                <tr>
                    <td style="padding:10px 16px;">
                        <span style="display:block; color:#768390; font-size:12px; font-weight:500; margin-bottom:6px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">Error Message</span>
                        <table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation">
                            <tr>
                                <td style="background-color:#161b22; border:1px solid #30363d; border-radius:5px; padding:10px 14px; font-family:'SFMono-Regular',Consolas,'Liberation Mono',Menlo,monospace; font-size:12px; color:#ffa198; word-break:break-word; line-height:1.6;">{{ $errorMessage }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
                @endif
            </table>
        </td>
    </tr>
</table>
@endif
<br />

<p style="color:#adbac7; font-size:14px; line-height:1.7; margin:0; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
    Please investigate this issue as soon as possible. If you believe this is a false positive, verify the site manually.
</p>
@endsection

@section('footer-extra')
<p style="color:#768390; font-size:11px; line-height:1.7; margin:0 0 3px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
    Alert generated at {{ now()->format('Y-m-d H:i:s T') }}
</p>
@endsection
