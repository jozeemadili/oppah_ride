<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="description" content="{{ config('app.name') }} admin sign in" />
    <link rel="icon" href="{{ asset('assets/images/favicon.png') }}" type="image/x-icon" />
    <title>Sign in | {{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <style>
        /* Sign-in page: stands alone (no admin theme CSS), Oppah green + gold. */
        :root {
            --green-900: #0b2e1f; --green-800: #0f3d2a; --green-700: #155236; --green-600: #1e7a4c;
            --green-500: #27935c; --green-100: #e4f2ea; --gold: #f2c94c; --gold-ink: #3d2f00;
            --ink: #14201a; --muted: #66756c; --line: #dfe6e2; --field: #f6f8f7; --card: #ffffff;
            --danger: #c8372d; --danger-bg: #fdecea; --ok: #1e7a4c; --ok-bg: #e4f2ea;
            --page: #f2f5f3;
        }
        * { box-sizing: border-box; }
        html, body { height: 100%; margin: 0; }
        body {
            font-family: "Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            color: var(--ink); background: var(--page); -webkit-font-smoothing: antialiased;
        }
        a { color: var(--green-600); text-decoration: none; font-weight: 600; }
        a:hover { text-decoration: underline; }

        .shell { min-height: 100%; display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr); }

        /* ---- brand side ---- */
        .brand {
            position: relative; overflow: hidden; color: #fff; padding: 48px 56px;
            display: flex; flex-direction: column; justify-content: space-between;
            background:
                radial-gradient(900px 500px at 110% -10%, rgba(242, 201, 76, .22), transparent 60%),
                radial-gradient(700px 600px at -20% 120%, rgba(39, 147, 92, .55), transparent 60%),
                linear-gradient(160deg, var(--green-800), var(--green-900));
        }
        /* faint timber grain */
        .brand::before {
            content: ""; position: absolute; inset: 0; opacity: .07; pointer-events: none;
            background: repeating-linear-gradient(100deg, #fff 0 1px, transparent 1px 22px),
                        repeating-linear-gradient(98deg, #fff 0 1px, transparent 1px 57px);
        }
        .brand > * { position: relative; }
        .logo-chip {
            display: inline-flex; align-items: center; background: #fff; border-radius: 16px;
            padding: 12px 20px; box-shadow: 0 10px 30px rgba(0, 0, 0, .18);
        }
        .logo-chip img { height: 58px; display: block; }
        .brand h1 { font-size: clamp(28px, 3vw, 42px); line-height: 1.12; letter-spacing: -.02em; margin: 0 0 14px; font-weight: 800; max-width: 15ch; }
        .brand h1 span { color: var(--gold); }
        .brand p.lead { font-size: 16px; line-height: 1.6; color: rgba(255, 255, 255, .78); max-width: 44ch; margin: 0 0 30px; }
        .features { list-style: none; padding: 0; margin: 0; display: grid; gap: 14px; }
        .features li { display: flex; gap: 12px; align-items: center; font-size: 15px; color: rgba(255, 255, 255, .92); }
        .features .fi {
            width: 38px; height: 38px; border-radius: 12px; flex: none; display: grid; place-items: center;
            background: rgba(255, 255, 255, .1); border: 1px solid rgba(255, 255, 255, .16);
        }
        .features svg { width: 19px; height: 19px; stroke: var(--gold); }

        /* floating "live" cards: a hint of what the portal does */
        .float-stack { position: absolute; right: 40px; top: 120px; display: grid; gap: 12px; width: 250px; }
        .glass {
            display: flex; gap: 10px; align-items: center; padding: 12px 14px; border-radius: 16px;
            background: rgba(255, 255, 255, .1); border: 1px solid rgba(255, 255, 255, .18);
            backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px);
            box-shadow: 0 12px 30px rgba(0, 0, 0, .18); animation: drift 7s ease-in-out infinite;
        }
        .glass:nth-child(2) { margin-left: 34px; animation-delay: -2.3s; }
        .glass:nth-child(3) { margin-left: 10px; animation-delay: -4.6s; }
        .glass .gi { width: 34px; height: 34px; border-radius: 10px; display: grid; place-items: center; flex: none; background: var(--gold); }
        .glass .gi svg { width: 18px; height: 18px; stroke: var(--gold-ink); }
        .glass b { display: block; font-size: 13px; font-weight: 700; }
        .glass small { font-size: 12px; color: rgba(255, 255, 255, .7); }
        @keyframes drift { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-8px); } }

        .brand-foot { font-size: 13px; color: rgba(255, 255, 255, .6); display: flex; gap: 18px; flex-wrap: wrap; }

        /* ---- form side ---- */
        .side { display: flex; align-items: center; justify-content: center; padding: 40px 24px; }
        .card { width: 100%; max-width: 420px; animation: rise .5s ease-out both; }
        @keyframes rise { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: none; } }
        .mobile-logo { display: none; }
        .hello { display: inline-flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; color: var(--green-600); background: var(--green-100); border-radius: 999px; padding: 6px 12px; margin-bottom: 16px; }
        .hello .pulse { width: 8px; height: 8px; border-radius: 50%; background: var(--green-500); box-shadow: 0 0 0 0 rgba(39, 147, 92, .5); animation: pulse 2s infinite; }
        @keyframes pulse { 70% { box-shadow: 0 0 0 8px rgba(39, 147, 92, 0); } 100% { box-shadow: 0 0 0 0 rgba(39, 147, 92, 0); } }
        .card h2 { font-size: 30px; letter-spacing: -.02em; margin: 0 0 6px; font-weight: 800; }
        .card .sub { color: var(--muted); margin: 0 0 28px; font-size: 15px; }

        .alert { display: flex; gap: 10px; align-items: flex-start; border-radius: 14px; padding: 12px 14px; font-size: 14px; margin-bottom: 18px; }
        .alert svg { width: 18px; height: 18px; flex: none; margin-top: 1px; }
        .alert.err { background: var(--danger-bg); color: var(--danger); }
        .alert.err svg { stroke: var(--danger); }
        .alert.ok { background: var(--ok-bg); color: var(--ok); }
        .alert.ok svg { stroke: var(--ok); }

        .field { position: relative; margin-bottom: 16px; }
        .field input {
            width: 100%; height: 58px; border-radius: 14px; border: 1.5px solid var(--line); background: var(--field);
            padding: 22px 48px 6px 46px; font: inherit; font-size: 15px; color: var(--ink); outline: none;
            transition: border-color .15s, background .15s, box-shadow .15s;
        }
        .field input:hover { border-color: #c9d4ce; }
        .field input:focus { border-color: var(--green-600); background: #fff; box-shadow: 0 0 0 4px rgba(30, 122, 76, .12); }
        .field label {
            position: absolute; left: 46px; top: 19px; font-size: 15px; color: var(--muted); pointer-events: none;
            transition: top .15s, font-size .15s, color .15s;
        }
        .field input:focus + label, .field input:not(:placeholder-shown) + label { top: 9px; font-size: 12px; font-weight: 600; color: var(--green-600); }
        .field .ico { position: absolute; left: 15px; top: 19px; width: 20px; height: 20px; stroke: var(--muted); pointer-events: none; }
        .field input:focus ~ .ico { stroke: var(--green-600); }
        .field.bad input { border-color: var(--danger); }
        .field .msg { color: var(--danger); font-size: 13px; margin: 6px 4px 0; }
        .eye {
            position: absolute; right: 8px; top: 9px; width: 40px; height: 40px; border: 0; border-radius: 10px;
            background: transparent; cursor: pointer; display: grid; place-items: center;
        }
        .eye:hover { background: #e9eeeb; }
        .eye:focus-visible { outline: 2px solid var(--green-600); }
        .eye svg { width: 20px; height: 20px; stroke: var(--muted); }
        .eye .off { display: none; }
        .eye.on .on { display: none; } .eye.on .off { display: block; }
        .caps { display: none; align-items: center; gap: 6px; color: #8a5a00; font-size: 13px; margin: 6px 4px 0; }
        .caps.show { display: flex; }

        .row { display: flex; align-items: center; justify-content: space-between; margin: 4px 0 22px; font-size: 14px; }
        .switch { display: inline-flex; align-items: center; gap: 10px; cursor: pointer; color: var(--muted); user-select: none; }
        .switch input { position: absolute; opacity: 0; width: 1px; height: 1px; }
        .switch .track { width: 40px; height: 22px; border-radius: 999px; background: #cfd8d3; position: relative; transition: background .2s; }
        .switch .track::after { content: ""; position: absolute; top: 3px; left: 3px; width: 16px; height: 16px; border-radius: 50%; background: #fff; transition: transform .2s; box-shadow: 0 1px 3px rgba(0, 0, 0, .2); }
        .switch input:checked + .track { background: var(--green-600); }
        .switch input:checked + .track::after { transform: translateX(18px); }
        .switch input:focus-visible + .track { outline: 2px solid var(--green-600); outline-offset: 2px; }

        .btn {
            width: 100%; height: 56px; border: 0; border-radius: 14px; font: inherit; font-size: 16px; font-weight: 700;
            cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 10px;
            transition: transform .08s, box-shadow .2s, background .2s;
        }
        .btn:active { transform: scale(.985); }
        .btn-primary { color: #fff; background: linear-gradient(135deg, var(--green-500), var(--green-700)); box-shadow: 0 10px 24px rgba(30, 122, 76, .28); }
        .btn-primary:hover { box-shadow: 0 14px 30px rgba(30, 122, 76, .36); }
        .btn-primary:focus-visible { outline: 3px solid var(--gold); outline-offset: 2px; }
        .btn-primary svg { width: 20px; height: 20px; stroke: #fff; transition: transform .2s; }
        .btn-primary:hover svg { transform: translateX(3px); }
        .btn .spin { display: none; width: 20px; height: 20px; border: 2.5px solid rgba(255, 255, 255, .4); border-top-color: #fff; border-radius: 50%; animation: spin .7s linear infinite; }
        .btn.busy .spin { display: block; } .btn.busy .lbl-arrow { display: none; }
        @keyframes spin { to { transform: rotate(360deg); } }
        .btn-ghost { background: #fff; color: var(--ink); border: 1.5px solid var(--line); height: 50px; font-size: 15px; font-weight: 600; }
        .btn-ghost:hover { border-color: var(--green-600); color: var(--green-600); }
        .btn-ghost svg { width: 18px; height: 18px; stroke: currentColor; }

        .or { display: flex; align-items: center; gap: 12px; color: var(--muted); font-size: 13px; margin: 20px 0; }
        .or::before, .or::after { content: ""; flex: 1; height: 1px; background: var(--line); }
        .foot { margin-top: 28px; text-align: center; color: var(--muted); font-size: 13px; line-height: 1.8; }

        /* website preview */
        dialog { border: 0; padding: 0; border-radius: 20px; width: min(1100px, 94vw); box-shadow: 0 30px 80px rgba(0, 0, 0, .35); }
        dialog::backdrop { background: rgba(8, 24, 16, .6); backdrop-filter: blur(3px); }
        .dlg-head { display: flex; align-items: center; gap: 10px; padding: 12px 14px 12px 20px; border-bottom: 1px solid var(--line); }
        .dlg-head h3 { margin: 0; font-size: 16px; flex: 1; }
        .dlg-head .open { font-size: 14px; }
        .dlg-x { width: 36px; height: 36px; border: 0; border-radius: 10px; background: transparent; cursor: pointer; font-size: 22px; color: var(--muted); }
        .dlg-x:hover { background: #eef2f0; }
        dialog iframe { width: 100%; height: 75vh; border: 0; display: block; }

        /* ---- smaller screens ---- */
        @media (max-width: 1180px) { .float-stack { display: none; } }
        @media (max-width: 900px) {
            .shell { grid-template-columns: 1fr; }
            .brand { display: none; }
            .side { align-items: flex-start; padding: 0 0 32px; flex-direction: column; }
            .mobile-logo {
                display: flex; align-items: center; justify-content: center; width: 100%; padding: 34px 16px 60px;
                background: radial-gradient(500px 260px at 100% 0, rgba(242, 201, 76, .25), transparent 60%), linear-gradient(160deg, var(--green-800), var(--green-900));
            }
            .mobile-logo .logo-chip img { height: 46px; }
            .card { margin: -36px auto 0; background: var(--card); border-radius: 24px; padding: 26px 20px; box-shadow: 0 18px 40px rgba(11, 46, 31, .12); width: calc(100% - 32px); }
            .card h2 { font-size: 26px; }
        }
        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation: none !important; transition: none !important; } }
    </style>
</head>
<body>
@php
    $hour = (int) now('Africa/Dar_es_Salaam')->format('H');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $name = config('app.name');
@endphp

<div class="shell">
    <aside class="brand" aria-hidden="false">
        <div>
            <span class="logo-chip"><img src="{{ asset('assets/images/logo/oppah.png') }}" alt="{{ $name }}" /></span>
        </div>

        <div>
            <h1>Every ride, every driver, <span>one place.</span></h1>
            <p class="lead">Boda, Bajaji and cars across Tanzania: approve drivers, set fares, watch trips live and settle payouts.</p>
            <ul class="features">
                <li><span class="fi"><svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><path d="m7 14 4-4 3 3 5-6"/></svg></span>Live map of drivers and trips</li>
                <li><span class="fi"><svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18M5 21V10l7-5 7 5v11M9 21v-6h6v6"/></svg></span>Fares and surge per city and vehicle type</li>
                <li><span class="fi"><svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg></span>Driver documents reviewed before they go online</li>
            </ul>
        </div>

        <div class="float-stack" aria-hidden="true">
            <div class="glass"><span class="gi"><svg viewBox="0 0 24 24" fill="none" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9"/></svg></span><div><b>Trip completed</b><small>Kariakoo &rarr; Mlimani City</small></div></div>
            <div class="glass"><span class="gi"><svg viewBox="0 0 24 24" fill="none" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18M5 21V10l7-5 7 5v11"/></svg></span><div><b>Payment received</b><small>M-Pesa &middot; TZS 6,500</small></div></div>
            <div class="glass"><span class="gi"><svg viewBox="0 0 24 24" fill="none" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 12 2 2 4-4"/><circle cx="12" cy="12" r="9"/></svg></span><div><b>Driver waiting</b><small>Documents to review</small></div></div>
        </div>

        <div class="brand-foot">
            <span>&copy; {{ date('Y') }} {{ $name }}</span>
            <span>Admin portal</span>
        </div>
    </aside>

    <main class="side">
        <div class="mobile-logo"><span class="logo-chip"><img src="{{ asset('assets/images/logo/oppah.png') }}" alt="{{ $name }}" /></span></div>

        <div class="card">
            <span class="hello"><span class="pulse"></span>{{ $greeting }}</span>
            <h2>Welcome back</h2>
            <p class="sub">Sign in to the {{ $name }} portal.</p>

            @if($message = Session::get('error'))
                <div class="alert err" role="alert">
                    <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/></svg>
                    <span>{{ $message }}</span>
                </div>
            @endif
            @if($message = Session::get('success'))
                <div class="alert ok" role="status">
                    <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/></svg>
                    <span>{{ $message }}</span>
                </div>
            @endif

            <form method="post" action="{{ route('login.submit') }}" id="loginForm" novalidate>
                @csrf
                <div class="field {{ $errors->has('email') ? 'bad' : '' }}">
                    <input id="email" type="email" name="email" value="{{ old('email') }}" placeholder=" " required autocomplete="username" autofocus />
                    <label for="email">Email address</label>
                    <svg class="ico" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                    @if($errors->has('email'))<p class="msg">{{ $errors->first('email') }}</p>@endif
                </div>

                <div class="field {{ $errors->has('password') ? 'bad' : '' }}">
                    <input id="password" type="password" name="password" placeholder=" " required autocomplete="current-password" />
                    <label for="password">Password</label>
                    <svg class="ico" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                    <button type="button" class="eye" id="togglePassword" aria-label="Show password" aria-pressed="false">
                        <svg class="on" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg class="off" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.7 5.1A10.4 10.4 0 0 1 12 5c6.5 0 10 7 10 7a17 17 0 0 1-2.2 3.2M6.6 6.6A17 17 0 0 0 2 12s3.5 7 10 7a9.7 9.7 0 0 0 5.4-1.6M2 2l20 20"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
                    </button>
                    <p class="caps" id="capsWarn" role="status"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m12 4-8 8h5v6h6v-6h5z"/></svg>Caps Lock is on</p>
                    @if($errors->has('password'))<p class="msg">{{ $errors->first('password') }}</p>@endif
                </div>

                <button class="btn btn-primary" type="submit" id="signIn">
                    <span class="spin" aria-hidden="true"></span>
                    <span>Sign in</span>
                    <svg class="lbl-arrow" viewBox="0 0 24 24" fill="none" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                </button>
            </form>

            <p class="foot">
                &copy; {{ date('Y') }} {{ $name }}
            </p>
        </div>
    </main>
</div>


<script>
    (function () {
        var form = document.getElementById('loginForm');
        var pass = document.getElementById('password');
        var eye = document.getElementById('togglePassword');
        var caps = document.getElementById('capsWarn');
        var btn = document.getElementById('signIn');

        // Show / hide password.
        eye.addEventListener('click', function () {
            var show = pass.type === 'password';
            pass.type = show ? 'text' : 'password';
            eye.classList.toggle('on', show);
            eye.setAttribute('aria-pressed', show);
            eye.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            pass.focus();
        });

        // Warn when Caps Lock is on (a common cause of "wrong password").
        function capsCheck(e) {
            if (e.getModifierState) caps.classList.toggle('show', e.getModifierState('CapsLock'));
        }
        pass.addEventListener('keyup', capsCheck);
        pass.addEventListener('keydown', capsCheck);
        pass.addEventListener('blur', function () { caps.classList.remove('show'); });

        // Spinner while signing in; stop double clicks.
        form.addEventListener('submit', function (e) {
            if (!form.checkValidity()) {
                e.preventDefault();
                form.querySelectorAll('input[required]').forEach(function (i) {
                    i.closest('.field').classList.toggle('bad', !i.checkValidity());
                });
                (form.querySelector('input:invalid') || {}).focus && form.querySelector('input:invalid').focus();
                return;
            }
            pass.type = 'password';
            btn.classList.add('busy');
            btn.disabled = true;
        });
        form.querySelectorAll('input').forEach(function (i) {
            i.addEventListener('input', function () { i.closest('.field') && i.closest('.field').classList.remove('bad'); });
        });

        // Back button after sign-in can show a cached page with a busy button.
        window.addEventListener('pageshow', function () { btn.classList.remove('busy'); btn.disabled = false; });
    })();
</script>
</body>
</html>
