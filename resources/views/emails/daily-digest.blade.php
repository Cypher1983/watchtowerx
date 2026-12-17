@extends('emails.layouts.base')

@php
    $font = "-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif";
    $sections = array_filter([
        ['title' => 'Down now', 'color' => '#ffa198', 'rows' => $down],
        ['title' => 'Outages in the last 24 hours', 'color' => '#e3b341', 'rows' => $outages],
        ['title' => 'Certificates and domains expiring soon', 'color' => '#e3b341', 'rows' => $expiring],
        ['title' => 'Cron jobs needing attention', 'color' => '#e3b341', 'rows' => $cron],
        ['title' => 'New security findings', 'color' => '#ffa198', 'rows' => $security],
    ], fn ($section) => count($section['rows']) > 0);
@endphp

@section('title', 'Daily digest — ' . $date)
@section('preheader', '☀️ ' . ucfirst($headline) . '.')

@section('status-banner')
<table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation">
    <tr>
        <td style="background-color:#22272e; border-bottom:1px solid #30363d; padding:22px 32px;">
            <h1 style="margin:0; font-size:19px; font-weight:700; color:#e6edf3; font-family:{{ $font }}; line-height:1.3;">
                Daily digest
            </h1>
            <p style="margin:4px 0 0; font-size:13px; color:#768390; font-family:{{ $font }};">
                {{ $date }} · {{ ucfirst($headline) }}
            </p>
        </td>
    </tr>
</table>
@endsection

@section('content')
@if(count($sections) === 0 && $securityOpen === '')
<p style="color:#57ab5a; font-size:14px; line-height:1.7; margin:0 0 16px; font-family:{{ $font }};">
    All quiet: no outages in the last 24 hours and nothing needs attention.
</p>
@endif

@foreach($sections as $section)
<p style="color:#e6edf3; font-size:14px; font-weight:600; line-height:1.7; margin:0 0 8px; font-family:{{ $font }};">
    {{ $section['title'] }} ({{ count($section['rows']) }})
</p>
<table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation" style="margin:0 0 20px; border:1px solid #30363d; border-radius:6px; border-collapse:separate; background-color:#2a3037;">
    @foreach($section['rows'] as $row)
    <tr>
        <td style="padding:10px 14px; font-size:14px; font-weight:600; border-bottom:{{ !$loop->last ? '1px solid #30363d' : 'none' }}; font-family:{{ $font }};">
            <a href="{{ $row['url'] }}" style="color:#e6edf3; text-decoration:none;">{{ $row['name'] }}</a>
        </td>
        <td style="padding:10px 14px; color:{{ $section['color'] }}; font-size:13px; border-bottom:{{ !$loop->last ? '1px solid #30363d' : 'none' }}; font-family:{{ $font }};">
            {{ $row['detail'] }}
        </td>
    </tr>
    @endforeach
</table>
@endforeach

@if($securityOpen !== '')
<p style="color:#adbac7; font-size:14px; line-height:1.7; margin:0 0 16px; font-family:{{ $font }};">
    Open high and critical security findings: <strong style="color:#ffa198;">{{ $securityOpen }}</strong>. Each site and server page lists its own on the Security tab.
</p>
@endif

<p style="color:#adbac7; font-size:14px; line-height:1.7; margin:0 0 16px; font-family:{{ $font }};">
    {{ $sites }} sites monitored.
</p>

<p style="margin:0; font-family:{{ $font }};">
    <a href="{{ $dashboardUrl }}" style="display:inline-block; background-color:#238636; color:#ffffff; text-decoration:none; border-radius:6px; padding:10px 18px; font-size:14px; font-weight:600;">Open the dashboard</a>
</p>
@endsection

@section('footer-extra')
<p style="color:#768390; font-size:11px; line-height:1.7; margin:0 0 3px; font-family:{{ $font }};">
    You asked for the daily digest. Turn it off under Profile › Daily digest.
</p>
@endsection
