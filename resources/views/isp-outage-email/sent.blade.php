<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Email {{ $site->isp->name }} — {{ config('app.name') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font-family: system-ui, sans-serif; background: #1f2329; color: #e6e8eb; }
        main { max-width: 28rem; padding: 2rem; text-align: center; }
        h1 { font-size: 1.25rem; margin: 0 0 .5rem; }
        p { color: #a0a6ae; margin: 0; }
    </style>
</head>
<body>
    <main>
        @if ($notification->wasRecentlyCreated)
            <h1>Sending to {{ $site->isp->name }}</h1>
            <p>The outage email about {{ $site->name }} is on its way to {{ $notification->to_email }}. The ISP's Outage emails tab shows when it went out, or why it could not.</p>
        @else
            <h1>Already emailed</h1>
            <p>{{ $site->isp->name }} was already emailed about this outage of {{ $site->name }}, so nothing more was sent. The ISP's Outage emails tab has the details.</p>
        @endif
    </main>
</body>
</html>
