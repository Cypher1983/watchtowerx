@extends('emails.layouts.base')

@php
    $font = "-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif";
    $alerting = count($problems) > 0;
@endphp

@section('title', $alerting ? 'Cron Job Alert' : 'Cron Jobs Recovered')
@section('preheader', ($alerting ? '⏰ Cron job trouble on ' : '✅ Cron jobs recovered on ') . $server->name . '.')

@section('status-banner')
<table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation">
    <tr>
        <td style="background-color:{{ $alerting ? '#3c382c' : '#1f3a2c' }}; border-bottom:1px solid {{ $alerting ? '#4e442b' : '#2b5a3c' }}; padding:22px 32px;">
            <h1 style="margin:0; font-size:19px; font-weight:700; color:{{ $alerting ? '#e3b341' : '#57ab5a' }}; font-family:{{ $font }}; line-height:1.3;">
                {{ $alerting ? 'Cron Job Needs Attention' : 'Cron Jobs Recovered' }}
            </h1>
            <p style="margin:4px 0 0; font-size:13px; color:#768390; font-family:{{ $font }};">
                {{ $server->name }}
            </p>
        </td>
    </tr>
</table>
@endsection

@section('content')
@if($alerting)
<p style="color:#adbac7; font-size:14px; line-height:1.7; margin:0 0 12px; font-family:{{ $font }};">
    Cron jobs on <strong style="color:#e6edf3;">{{ $server->name }}</strong> failed or missed their schedule:
</p>
<table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation" style="margin:0 0 16px; border:1px solid #30363d; border-radius:6px; border-collapse:separate; background-color:#2a3037;">
    @foreach($problems as $problem)
    <tr>
        <td style="padding:10px 14px; color:#e6edf3; font-size:14px; font-weight:600; border-bottom:{{ !$loop->last ? '1px solid #30363d' : 'none' }}; font-family:{{ $font }};">
            {{ $problem['name'] }}
        </td>
        <td style="padding:10px 14px; color:#e3b341; font-size:13px; border-bottom:{{ !$loop->last ? '1px solid #30363d' : 'none' }}; font-family:{{ $font }};">
            {{ $problem['description'] }}
        </td>
    </tr>
    @endforeach
</table>
@endif

@if(count($recovered) > 0)
<p style="color:#adbac7; font-size:14px; line-height:1.7; margin:0 0 16px; font-family:{{ $font }};">
    Running normally again: <strong style="color:#57ab5a;">{{ implode(', ', $recovered) }}</strong>
</p>
@endif
@endsection

@section('footer-extra')
<p style="color:#768390; font-size:11px; line-height:1.7; margin:0 0 3px; font-family:{{ $font }};">
    Alert generated at {{ now()->format('Y-m-d H:i:s T') }}
</p>
@endsection
