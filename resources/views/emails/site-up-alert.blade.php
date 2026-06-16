@extends('emails.layouts.base')

@section('title', 'Site Recovery — ' . $site->name)
@section('preheader', '✅ ' . $site->name . ' is back online and responding normally.')

@section('status-banner')
<table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation">
    <tr>
        <td style="background-color:#263d33; border-bottom:1px solid #294c37; padding:22px 32px;">
            <table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation">
                <tr>
                    <td valign="middle">
                        <h1 style="margin:0; font-size:19px; font-weight:700; color:#7ee787; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif; line-height:1.3;">
                            Site Recovered
                        </h1>
                        <p style="margin:4px 0 0; font-size:13px; color:#768390; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                            {{ $site->name }} is back online
                        </p>
                    </td>
                    <td valign="middle" align="right" width="80">
                        <span style="display:inline-block; background-color:#274134; color:#7ee787; border:1px solid #2e613c; border-radius:12px; padding:4px 12px; font-size:11px; font-weight:700; letter-spacing:0.5px; text-transform:uppercase; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                            ONLINE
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
        <td style="background-color:#253631; border:1px solid #2c5a3a; color:#7ee787; border-radius:6px; padding:14px 18px; font-size:14px; line-height:1.6; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
            <strong style="color:#56d364;">Good News!</strong>
            The monitored site <strong style="color:#e6edf3;">{{ $site->name }}</strong> is back online and responding normally.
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
                        <span style="display:inline-block; min-width:150px; color:#768390; font-size:12px; font-weight:500; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">Current Status</span>
                        <span style="display:inline-block; background-color:#274134; color:#7ee787; border:1px solid #2e613c; border-radius:12px; padding:2px 10px; font-size:12px; font-weight:700; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                            Online ✓
                        </span>
                    </td>
                </tr>
                <tr>
                    <td style="padding:10px 16px; border-bottom:1px solid #30363d;">
                        <span style="display:inline-block; min-width:150px; color:#768390; font-size:12px; font-weight:500; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">Last Checked</span>
                        <span style="color:#e6edf3; font-size:14px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">{{ $site->last_checked_at->format('Y-m-d H:i:s T') }}</span>
                    </td>
                </tr>
                @if($site->last_downtime_at)
                <tr>
                    <td style="padding:10px 16px;">
                        <span style="display:inline-block; min-width:150px; color:#768390; font-size:12px; font-weight:500; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">Was Down Since</span>
                        <span style="color:#e6edf3; font-size:14px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">{{ $site->last_downtime_at->format('Y-m-d H:i:s T') }}</span>
                    </td>
                </tr>
                @endif
            </table>
        </td>
    </tr>
</table>
<br />

{{-- Recovery Info Card --}}
@if($site->last_downtime_at)
<table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation" style="margin:0 0 20px; border:1px solid #30363d; border-radius:6px; border-collapse:separate;">
    <tr>
        <td style="background-color:#161b22; padding:10px 16px; border-bottom:1px solid #30363d; border-radius:6px 6px 0 0;">
            <h3 style="margin:0; font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:0.6px; color:#8b949e; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                Recovery Summary
            </h3>
        </td>
    </tr>
    <tr>
        <td style="background-color:#2a3037; padding:0; border-radius:0 0 6px 6px;">
            <table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation">
                <tr>
                    <td style="padding:10px 16px; border-bottom:1px solid #30363d;">
                        <span style="display:inline-block; min-width:150px; color:#768390; font-size:12px; font-weight:500; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">Total Downtime</span>
                        <span style="color:#e3b341; font-size:14px; font-weight:600; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">{{ $downtime_duration }}</span>
                    </td>
                </tr>
                <tr>
                    <td style="padding:10px 16px; {{ $average_response_time > 0 ? 'border-bottom:1px solid #30363d;' : '' }}">
                        <span style="display:inline-block; min-width:150px; color:#768390; font-size:12px; font-weight:500; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">Consecutive Failures</span>
                        <span style="color:#e6edf3; font-size:14px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">{{ $site->consecutive_failures }}</span>
                    </td>
                </tr>
                @if($average_response_time > 0)
                <tr>
                    <td style="padding:10px 16px;">
                        <span style="display:inline-block; min-width:150px; color:#768390; font-size:12px; font-weight:500; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">Avg. Response Time</span>
                        <span style="color:#7ee787; font-size:14px; font-weight:600; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">{{ $average_response_time }}ms</span>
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
    The site is now responding normally. No further action is required. Monitoring will continue and you will be notified if any issues occur again.
</p>
@endsection

@section('footer-extra')
<p style="color:#768390; font-size:11px; line-height:1.7; margin:0 0 3px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
    Recovery notification generated at {{ now()->format('Y-m-d H:i:s T') }}
</p>
@endsection
