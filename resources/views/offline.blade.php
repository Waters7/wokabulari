<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#007D71">
    <title>{{ __('Koneksi terputus · WOKABULARI') }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #F5FBFA; color: #0B3B38; font-family: 'Plus Jakarta Sans', system-ui, sans-serif; padding: 1.5rem; text-align: center; }
        img { width: 7rem; height: 7rem; }
        h1 { font-family: 'Baloo 2', system-ui, sans-serif; font-size: 1.75rem; margin: 1rem 0 .25rem; }
        p { max-width: 22rem; margin: 0 auto 1.25rem; line-height: 1.5; color: rgba(18, 59, 45, .75); }
        a, button { display: inline-flex; min-height: 44px; align-items: center; padding: 0 1.25rem; border-radius: 9999px; border: 0; background: #007D71; color: #fff; font-weight: 700; font-size: 1rem; text-decoration: none; cursor: pointer; }
    </style>
</head>
<body>
    <main>
        <img src="/images/brand/logo-mark.svg" alt="">
        <h1>{{ __('Koneksi terputus') }}</h1>
        <p>{{ __('Periksa mode pesawat, data seluler, atau Wi-Fi. Materi yang sudah pernah dibuka tetap bisa diakses.') }}</p>
        <button type="button" onclick="location.reload()">{{ __('Coba lagi') }}</button>
    </main>
</body>
</html>
