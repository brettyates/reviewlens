{{-- Static error page: no Vite build, session or database, since a 500 or 503 may mean one of those is what failed. --}}
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="robots" content="noindex">
        <title>@yield('title') · ReviewLens</title>
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <style>
            :root { color-scheme: light dark; --bg: #f7f8fa; --fg: #0f172a; --muted: rgba(15, 23, 42, 0.66); --line: rgba(15, 23, 42, 0.08); --card: #fff; }
            @media (prefers-color-scheme: dark) { :root { --bg: #0e1116; --fg: #e6eaf0; --muted: rgba(230, 234, 240, 0.66); --line: rgba(226, 232, 240, 0.07); --card: #151a21; } }
            * { box-sizing: border-box; }
            body { margin: 0; min-height: 100dvh; background: var(--bg); color: var(--fg); font: 16px/1.5 ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif; }
            header { border-bottom: 1px solid var(--line); background: var(--card); }
            .wrap { max-width: 64rem; margin: 0 auto; padding: 0.75rem 1rem; }
            .brand { display: inline-flex; align-items: center; min-height: 2.75rem; font-size: 1.125rem; font-weight: 600; color: inherit; text-decoration: none; }
            main .wrap { padding-top: 1.5rem; padding-bottom: 2rem; }
            .status { margin: 0; font-size: 0.875rem; font-weight: 500; color: var(--muted); }
            h1 { margin: 1rem 0; font-size: 1.5rem; line-height: 1.25; }
            p.message { margin: 0 0 1rem; max-width: 42rem; overflow-wrap: anywhere; }
            .button { display: inline-flex; align-items: center; justify-content: center; min-height: 2.75rem; padding: 0 1.25rem; border: 1px solid var(--line); border-radius: 0.5rem; color: inherit; font-weight: 500; text-decoration: none; }
            @media (min-width: 768px) { .wrap { padding-left: 1.5rem; padding-right: 1.5rem; } main .wrap { padding-top: 2.5rem; } }
        </style>
    </head>
    <body>
        <header><div class="wrap"><a class="brand" href="/">ReviewLens</a></div></header>
        <main>
            <div class="wrap">
                <p class="status">Error @yield('code')</p>
                <h1>@yield('title')</h1>
                <p class="message" data-testid="error-message">@yield('message')</p>
                <a class="button" href="/">Back to ReviewLens</a>
            </div>
        </main>
    </body>
</html>
