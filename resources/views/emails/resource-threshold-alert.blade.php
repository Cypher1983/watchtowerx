@extends('emails.layouts.base')

@section('title', 'Resource Usage Alert')
@section('preheader', '⚠️ Resource thresholds exceeded on ' . (count($servers) === 1 ? $servers[0]['server']->name : count($servers) . ' servers') . '.')

@section('status-banner')
<table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation">
    <tr>
        <td style="background-color:#3c382c; border-bottom:1px solid #4e442b; padding:22px 32px;">
            <table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation">
                <tr>
                    <td valign="middle">
                        <h1 style="margin:0; font-size:19px; font-weight:700; color:#e3b341; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif; line-height:1.3;">
                            Resource Threshold Exceeded
                        </h1>
                        <p style="margin:4px 0 0; font-size:13px; color:#768390; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                            @if(count($servers) === 1)
                                {{ $servers[0]['server']->name }}
                            @else
                                {{ count($servers) }} servers require attention
                            @endif
                        </p>
                    </td>
                    <td valign="middle" align="right" width="90">
                        <span style="display:inline-block; background-color:#423c2c; color:#e3b341; border:1px solid #685529; border-radius:12px; padding:4px 12px; font-size:11px; font-weight:700; letter-spacing:0.5px; text-transform:uppercase; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                            WARNING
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
        <td style="background-color:#34322d; border:1px solid #604f2a; color:#e3b341; border-radius:6px; padding:14px 18px; font-size:14px; line-height:1.6; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
            <strong style="color:#f0c24b;">Alert:</strong>
            @if(count($servers) === 1)
                One or more resource metrics on <strong style="color:#e6edf3;">{{ $servers[0]['server']->name }}</strong> have crossed a usage threshold and may require attention.
            @else
                Resource metrics on <strong style="color:#e6edf3;">{{ count($servers) }} servers</strong> have crossed usage thresholds and may require attention.
            @endif
        </td>
    </tr>
</table>
<br />

{{-- Per-server blocks --}}
@foreach($servers as $entry)
    @php $server = $entry['server']; $crossings = $entry['crossings']; @endphp

    <table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation" style="margin:0 0 16px; border:1px solid #30363d; border-radius:6px; border-collapse:separate;">

        {{-- Server header --}}
        <tr>
            <td style="background-color:#161b22; padding:12px 16px; border-bottom:1px solid #30363d; border-radius:6px 6px 0 0;">
                <table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation">
                    <tr>
                        <td valign="middle">
                            <span style="font-size:14px; font-weight:700; color:#e6edf3; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                                {{ $server->name }}
                            </span>
                            @if($server->url)
                            <br>
                            <span style="font-size:12px; color:#79c0ff; word-break:break-all; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                                {{ $server->url }}
                            </span>
                            @endif
                        </td>
                        <td valign="middle" align="right">
                            <span style="display:inline-block; background-color:#322e22; color:#e3b341; border:1px solid #4e4122; border-radius:10px; padding:2px 10px; font-size:11px; font-weight:600; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                                {{ count($crossings) }} {{ count($crossings) === 1 ? 'metric' : 'metrics' }}
                            </span>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
        <td style="background-color:#2a3037; padding:0; border-radius:0 0 6px 6px;">

        {{-- Metrics table --}}
        <table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation" style="border-collapse:collapse;">
            <thead>
                <tr>
                    <th style="background-color:#1c2128; color:#8b949e; font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:0.5px; padding:9px 14px; text-align:left; border-bottom:1px solid #30363d; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                        Metric
                    </th>
                    <th style="background-color:#1c2128; color:#8b949e; font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:0.5px; padding:9px 14px; text-align:left; border-bottom:1px solid #30363d; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                        Current Usage
                    </th>
                    <th style="background-color:#1c2128; color:#8b949e; font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:0.5px; padding:9px 14px; text-align:left; border-bottom:1px solid #30363d; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                        Threshold
                    </th>
                </tr>
            </thead>
            <tbody>
                @foreach($crossings as $i => $crossing)
                <tr style="{{ $i % 2 === 1 ? 'background-color:rgba(255,255,255,0.02);' : '' }}">
                    <td style="padding:10px 14px; color:#adbac7; font-size:14px; border-bottom:{{ !$loop->last ? '1px solid #30363d' : 'none' }}; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                        {{ $crossing['label'] }}
                    </td>
                    <td style="padding:10px 14px; border-bottom:{{ !$loop->last ? '1px solid #30363d' : 'none' }};">
                        @if($crossing['threshold'] >= 90)
                            <span style="display:inline-block; background-color:#492f33; color:#ffa198; border:1px solid #783839; border-radius:12px; padding:2px 10px; font-size:12px; font-weight:700; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                                {{ round($crossing['value'], 2) }}%
                            </span>
                        @else
                            <span style="display:inline-block; background-color:#423c2c; color:#e3b341; border:1px solid #685529; border-radius:12px; padding:2px 10px; font-size:12px; font-weight:700; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                                {{ round($crossing['value'], 2) }}%
                            </span>
                        @endif
                    </td>
                    <td style="padding:10px 14px; color:#768390; font-size:13px; border-bottom:{{ !$loop->last ? '1px solid #30363d' : 'none' }}; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
                        {{ $crossing['threshold'] }}%
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>

        </td>
        </tr>
    </table>
    <br />
@endforeach

<p style="color:#adbac7; font-size:14px; line-height:1.7; margin:0; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
    Please investigate and take corrective action if necessary.
</p>
@endsection

@section('footer-extra')
<p style="color:#768390; font-size:11px; line-height:1.7; margin:0 0 3px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
    Alert generated at {{ now()->format('Y-m-d H:i:s T') }}
</p>
@endsection
