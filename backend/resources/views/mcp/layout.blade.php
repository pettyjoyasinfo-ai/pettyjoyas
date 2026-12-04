<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · Petty Joyas</title>
    <style>
        :root { --brand: #821f40; --ink: #1a1a1a; --muted: #6b6b6b; --line: #e7e2dc; --bg: #f7f4f1; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px 16px;
               background: var(--bg); color: var(--ink); font: 15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        .card { width: 100%; max-width: 420px; background: #fff; border: 1px solid var(--line); border-radius: 18px;
                padding: 32px 28px; box-shadow: 0 10px 30px rgba(0,0,0,.05); }
        .brand { display: flex; align-items: center; justify-content: center; gap: 10px; margin-bottom: 22px; }
        .brand img { width: 40px; height: 40px; }
        .brand span { letter-spacing: .25em; font-size: 15px; }
        h1 { font-size: 20px; margin: 0 0 6px; text-align: center; font-weight: 600; }
        p.lead { margin: 0 0 22px; color: var(--muted); text-align: center; font-size: 14px; }
        label { display: block; font-size: 13px; font-weight: 600; margin: 14px 0 6px; }
        input[type=email], input[type=password] { width: 100%; padding: 11px 13px; border: 1px solid var(--line);
                border-radius: 12px; font: inherit; outline: none; }
        input:focus { border-color: var(--brand); }
        .btn { display: block; width: 100%; padding: 12px; border-radius: 12px; border: 1px solid var(--brand);
               background: var(--brand); color: #fff; font: inherit; font-weight: 600; cursor: pointer; margin-top: 18px; }
        .btn.secondary { background: #fff; color: var(--ink); border-color: var(--line); }
        .row { display: flex; gap: 10px; }
        .row form { flex: 1; }
        .error { background: #fdecef; color: #9b1c3a; border-radius: 10px; padding: 10px 12px; font-size: 13px; margin-bottom: 8px; }
        ul.perms { margin: 0 0 6px; padding-left: 18px; font-size: 14px; }
        ul.perms li { margin: 4px 0; }
        .note { font-size: 12px; color: var(--muted); margin-top: 16px; text-align: center; }
    </style>
</head>
<body>
<main class="card">
    <div class="brand">
        <img src="https://www.pettyjoyas.com.ar/assets/img/logo/petty-mark.png" alt="">
        <span>PETTY JOYAS</span>
    </div>
    @yield('content')
</main>
</body>
</html>
