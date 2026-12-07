@props(['code', 'title', 'links' => true])

{{--
    Layout for the error pages. It stands alone on purpose: no session,
    database or built assets, because any of those may be what went wrong
    (and an unmatched URL has no session at all). It follows the device's
    light or dark setting, and the colours match resources/css/app.css.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} · {{ config('app.name') }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style>
        :root {
            --canvas: #f6f4ef; --surface: #fbfaf7; --line: #dfdbd0; --ink: #161614; --ink-muted: #5c5a54;
            --accent: #c85a32; --brand: #b9512b; --brand-hover: #a2441f; --brand-ink: #9e421d; --on-brand: #fff;
            color-scheme: light;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --canvas: #141311; --surface: #1c1b18; --line: #2f2c27; --ink: #ece8df; --ink-muted: #ada79b;
                --accent: #e07a52; --brand: #e07a52; --brand-hover: #eb916d; --brand-ink: #f0a07f; --on-brand: #161614;
                color-scheme: dark;
            }
        }
        * { box-sizing: border-box; margin: 0; }
        body { min-height: 100vh; display: grid; place-items: center; padding: 3rem 1rem; background: var(--canvas); color: var(--ink); font: 1rem/1.6 'Plus Jakarta Sans', system-ui, sans-serif; }
        main { width: 100%; max-width: 30rem; }
        .logo span { display: inline-flex; align-items: center; gap: .6rem; font-size: 1.125rem; font-weight: 700; letter-spacing: -.02em; }
        .logo svg { height: 2rem; width: auto; }
        .logo span span { display: inline; }
        .logo .text-accent { color: var(--accent); }
        .code { margin-top: 2.5rem; font: 500 .75rem/1 'JetBrains Mono', ui-monospace, monospace; letter-spacing: .14em; text-transform: uppercase; color: var(--brand-ink); }
        h1 { margin-top: .9rem; font: 400 2.75rem/1.08 'Instrument Serif', Georgia, serif; letter-spacing: -.02em; text-wrap: balance; }
        .message { margin-top: 1rem; color: var(--ink-muted); }
        .links { display: flex; flex-wrap: wrap; gap: .75rem; margin-top: 2rem; padding-top: 1.5rem; border-top: 1px solid var(--line); }
        .links a { padding: .6rem 1.1rem; border: 1px solid var(--line); border-radius: .5rem; background: var(--surface); color: var(--ink); font-size: .875rem; font-weight: 600; text-decoration: none; }
        .links a.primary { border-color: var(--brand); background: var(--brand); color: var(--on-brand); }
        .links a.primary:hover { border-color: var(--brand-hover); background: var(--brand-hover); }
        .links a:focus-visible { outline: 2px solid var(--brand); outline-offset: 2px; }
    </style>
</head>
<body>
    <main>
        <div class="logo"><x-logo /></div>
        <p class="code">Error {{ $code }}</p>
        <h1>{{ $title }}</h1>
        <p class="message">{{ $slot }}</p>
        @if ($links)
            <nav class="links" aria-label="Where to go next">
                <a href="/dashboard" class="primary">Go to dashboard</a>
                <a href="/">Home page</a>
            </nav>
        @endif
    </main>
</body>
</html>
