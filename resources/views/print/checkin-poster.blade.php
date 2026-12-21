{{-- Poster QR absen (dokumen cetak, selalu berbahasa Indonesia). --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>QR absen · {{ $session->topic }}</title>
    <style>
        @page { size: A4; margin: 15mm; }
        body { margin: 0; font-family: 'Plus Jakarta Sans', system-ui, sans-serif; color: #0B3B38; text-align: center; }
        main { max-width: 170mm; margin: 0 auto; padding: 8mm 0; }
        .program { font-size: 14pt; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #007D71; }
        h1 { font-size: 30pt; margin: 4mm 0 2mm; }
        .topic { font-size: 18pt; font-weight: 700; margin: 0; }
        .date { font-size: 13pt; margin: 2mm 0 8mm; }
        .qr svg { width: 120mm; height: auto; }
        ol { text-align: left; font-size: 13pt; line-height: 1.6; max-width: 140mm; margin: 8mm auto 0; }
        .url { font-family: monospace; font-size: 10pt; word-break: break-all; margin-top: 6mm; color: #345; }
        button { margin-top: 6mm; padding: 3mm 8mm; border: 0; border-radius: 99px; background: #007D71; color: #fff; font-size: 12pt; font-weight: 700; cursor: pointer; }
        @media print { button { display: none; } }
    </style>
</head>
<body>
    <main>
        <div class="program">{{ setting('program.name') }} · {{ setting('program.organizer') }}</div>
        <h1>Scan untuk absen</h1>
        <p class="topic">{{ $session->topic }}</p>
        <p class="date">{{ tanggal_panjang($session->date) }} · {{ $session->timeRange() }} WITA</p>
        <div class="qr">{!! $qr !!}</div>
        <ol>
            <li>Buka kamera HP, arahkan ke kode QR di atas.</li>
            <li>Isi nama lengkap, instansi, jabatan, dan pilih <strong>Onsite</strong> atau <strong>Online</strong>.</li>
            <li>Ketik No. HP, lalu tekan <strong>Kirim</strong>. Peserta dan pengajar memakai nomor yang terdaftar di Wokabulari.</li>
        </ol>
        <p class="url">{{ $url }}</p>
        <button type="button" onclick="window.print()">Cetak</button>
    </main>
</body>
</html>
