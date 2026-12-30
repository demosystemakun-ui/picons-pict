@php
    $user    = auth()->user();
    $message = isset($exception) ? $exception->getMessage() : '';

    // Pesan bawaan Laravel/Spatie diganti kalimat yang lebih jelas
    $generic = ['', 'User does not have the right roles.', 'User does not have the right permissions.', 'This action is unauthorized.'];
    if (in_array($message, $generic, true)) {
        $message = 'Your role does not include access to this module. If you need it for your work, ask a PICONS administrator.';
    }

    $back = url()->previous() !== url()->current() ? url()->previous() : url('/');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>403 Access Denied | PICONS PICT</title>
    <link rel="icon" type="image/png" href="{{ asset('logo/pict.png') }}">
    <style>
        :root {
            color-scheme: light;
            --page: #f3f5f9; --surface: #ffffff; --text: #101a33; --muted: #5b6478;
            --line: #dfe3ec; --navy: #1e3a8a; --red: #d9232e;
        }
        @media (prefers-color-scheme: dark) {
            :root { color-scheme: dark; --page: #0c1222; --surface: #141c31; --text: #eef1f8; --muted: #9aa5bd; --line: #28324d; }
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            min-height: 100vh; display: flex; flex-direction: column;
            background: var(--page); color: var(--text);
            font: 15px/1.6 "Segoe UI", system-ui, -apple-system, sans-serif;
        }
        header { background: #fff; border-bottom: 3px solid var(--navy); padding: 12px 24px; }
        header img { display: block; height: 52px; width: auto; }
        main { flex: 1; display: grid; place-items: center; padding: 32px 16px; }
        .card {
            width: 100%; max-width: 760px; display: grid; grid-template-columns: 240px 1fr;
            background: var(--surface); border: 1px solid var(--line); border-radius: 10px; overflow: hidden;
            box-shadow: 0 18px 40px -24px rgba(16, 26, 51, .35);
        }
        .code { background: var(--navy); color: #fff; padding: 32px 24px; display: flex; flex-direction: column; justify-content: space-between; gap: 24px; }
        .code strong { font-size: 76px; line-height: 1; letter-spacing: -2px; }
        /* Palang gerbang terminal */
        .gate { height: 12px; border-radius: 2px; background: repeating-linear-gradient(-45deg, var(--red) 0 14px, #fff 14px 28px); }
        .body { padding: 32px; min-width: 0; }
        h1 { font-size: 22px; line-height: 1.35; margin-bottom: 10px; }
        p { color: var(--muted); }
        dl { margin-top: 24px; border-top: 1px solid var(--line); }
        dl div { display: grid; grid-template-columns: 80px 1fr; gap: 12px; padding: 10px 0; border-bottom: 1px solid var(--line); }
        dt { color: var(--muted); }
        dd { font-weight: 600; overflow-wrap: anywhere; }
        .actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 24px; }
        .btn { padding: 9px 18px; border-radius: 6px; border: 1px solid var(--line); color: var(--text); text-decoration: none; font-weight: 600; }
        .btn:hover { border-color: var(--muted); }
        .btn-primary { background: var(--navy); border-color: var(--navy); color: #fff; }
        .btn-primary:hover { filter: brightness(1.15); }
        .btn:focus-visible { outline: 3px solid var(--red); outline-offset: 2px; }
        footer { text-align: center; padding: 16px; font-size: 13px; color: var(--muted); }
        @media (max-width: 640px) {
            .card { grid-template-columns: 1fr; }
            .code { padding: 24px; }
            .code strong { font-size: 56px; }
            .body { padding: 24px; }
        }
    </style>
</head>
<body>
    <header>
        <a href="{{ url('/') }}"><img src="{{ asset('logo/pict.png') }}" alt="Patimban International Car Terminal"></a>
    </header>

    <main>
        <section class="card">
            <div class="code">
                <div>
                    <strong>403</strong>
                    <div>Access denied</div>
                </div>
                <div class="gate" aria-hidden="true"></div>
            </div>

            <div class="body">
                <h1>You don’t have permission to open this page</h1>
                <p>{{ $message }}</p>

                <dl>
                    @if($user)
                        <div><dt>User</dt><dd>{{ $user->name }}</dd></div>
                        <div><dt>Role</dt><dd>{{ method_exists($user, 'getRoleNames') ? ($user->getRoleNames()->implode(', ') ?: 'No role assigned') : 'Not specified' }}</dd></div>
                    @endif
                    <div><dt>Page</dt><dd>/{{ ltrim(request()->path(), '/') }}</dd></div>
                </dl>

                <div class="actions">
                    <a href="{{ url('/') }}" class="btn btn-primary">Go to Dashboard</a>
                    <a href="{{ $back }}" class="btn">Go back</a>
                </div>
            </div>
        </section>
    </main>

    <footer>PICONS · PT Patimban International Car Terminal</footer>
</body>
</html>