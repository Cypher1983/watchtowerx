<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Email {{ $isp->name }} — {{ config('app.name') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font-family: system-ui, sans-serif; background: #1f2329; color: #e6e8eb; }
        main { width: 100%; max-width: 36rem; padding: 2rem; box-sizing: border-box; }
        h1 { font-size: 1.25rem; margin: 0 0 .5rem; }
        p { color: #a0a6ae; margin: 0 0 1rem; }
        dl { display: grid; grid-template-columns: auto 1fr; gap: .25rem .75rem; margin: 0 0 1rem; font-size: .875rem; }
        dt { color: #a0a6ae; }
        dd { margin: 0; overflow-wrap: anywhere; }
        pre { white-space: pre-wrap; overflow-wrap: anywhere; font-family: inherit; font-size: .875rem; background: #2a2f37; border-radius: .5rem; padding: 1rem; margin: 0 0 1.5rem; }
        .actions { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; }
        button, .primary { padding: .75rem 1.5rem; border: 0; border-radius: .5rem; background: #3b82f6; color: #fff; font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; }
        .secondary { color: #a0a6ae; }
        .status { padding: .75rem 1rem; border-radius: .5rem; background: #2a2f37; margin: 0 0 1rem; color: #e6e8eb; }
        .hint { padding: .75rem 1rem; border-radius: .5rem; margin: 0 0 1rem; color: #e6e8eb; background: #2a2f37; border-left: 4px solid #a0a6ae; }
        .hint--connectivity { border-left-color: #f59e0b; }
        .hint--not_isp { border-left-color: #3b82f6; }
    </style>
</head>
<body>
    <main>
        <h1>Email {{ $isp->name }} about {{ $about }}</h1>

        @if ($hint)
            <p class="hint hint--{{ $hint['kind'] }}">{{ $hint['text'] }}</p>
        @endif
        @if ($sent)
            <p class="status" role="status">
                @if ($sent->status === \App\Models\IspNotification::STATUS_SENT)
                    WatchTowerX already emailed {{ $isp->name }} about this outage.
                @else
                    The email to {{ $isp->name }} about this outage is on its way.
                @endif
                See the ISP's Outage emails tab for the details.
            </p>
        @else
            <p>WatchTowerX will send this email and keep a record of it on the ISP's page.</p>
        @endif

        <dl>
            <dt>To</dt><dd>{{ $email['to'] }}</dd>
            @if ($email['cc'] !== [])
                <dt>CC</dt><dd>{{ implode(', ', $email['cc']) }}</dd>
            @endif
            <dt>Subject</dt><dd>{{ $email['subject'] }}</dd>
        </dl>
        <pre>{{ $email['body'] }}</pre>

        <div class="actions">
            @unless ($sent)
                <form method="POST" action="{{ $sendUrl }}">
                    @csrf
                    <button type="submit">Send email</button>
                </form>
            @endunless
            <a class="secondary" href="{{ $mailto }}">Open in my mail app instead</a>
        </div>
    </main>
</body>
</html>
