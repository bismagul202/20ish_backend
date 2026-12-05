<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Launch notifications | 20ISH</title>
</head>
<body style="background:#faf7f2;color:#500d1b;margin:0;padding:24px;font:16px/1.55 system-ui,sans-serif">
    <main style="max-width:560px;margin:8vh auto;padding:32px;background:#fff;border:1px solid #e4d5d8;border-radius:12px">
        <h1 style="font:36px Georgia,serif">Launch notifications</h1>
        @if ($subscriber->unsubscribed_at)
            <p>You’re unsubscribed from launch notifications for {{ $subscriber->category?->name ?? 'this category' }}.</p>
        @else
            <p>Stop receiving launch notifications for {{ $subscriber->category?->name ?? 'this category' }}.</p>
            <form method="post">
                @csrf
                <button style="background:#800020;color:white;padding:12px 18px;border:0;border-radius:4px;font:inherit;cursor:pointer">Unsubscribe</button>
            </form>
        @endif
        <p><a href="/" style="color:#800020">Back to 20ISH</a></p>
    </main>
</body>
</html>
