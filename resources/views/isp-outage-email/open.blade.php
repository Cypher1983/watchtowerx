<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta http-equiv="refresh" content="0;url={{ $mailto }}">
    <title>Email {{ $isp->name }} — {{ config('app.name') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font-family: system-ui, sans-serif; background: #1f2329; color: #e6e8eb; }
        main { max-width: 28rem; padding: 2rem; text-align: center; }
        h1 { font-size: 1.25rem; margin: 0 0 .5rem; }
        p { color: #a0a6ae; margin: 0 0 1.5rem; }
        a { display: inline-block; padding: .75rem 1.5rem; border-radius: .5rem; background: #3b82f6; color: #fff; text-decoration: none; font-weight: 600; }
        .hint { padding: .75rem 1rem; border-radius: .5rem; margin: 0 0 1rem; color: #e6e8eb; background: #2a2f37; border-left: 4px solid #a0a6ae; }
        .hint--connectivity { border-left-color: #f59e0b; }
        .hint--not_isp { border-left-color: #3b82f6; }
    </style>
</head>
<body>
    <main>
        <h1>Email {{ $isp->name }} about {{ $about }}</h1>
        <p>Your mail app should open with the outage email ready to send. If it does not, use the button.</p>
        @if ($hint)
            <p class="hint hint--{{ $hint['kind'] }}">{{ $hint['text'] }}</p>
        @endif
        <a href="{{ $mailto }}">Open email</a>
    </main>
</body>
</html>
