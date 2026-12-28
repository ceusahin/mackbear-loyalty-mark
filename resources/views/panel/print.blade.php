<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Mackbear {{ $branch->name }} | QR Kod</title>
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<link rel="manifest" href="{{ url('/manifest.webmanifest') }}?v=3">
<link rel="stylesheet" href="{{ asset('assets/css/fonts.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/app.css') }}?v=16">
</head>
<body class="print-body">
<div class="print-toolbar"><a class="btn outline" href="{{ route('panel.branches') }}"><x-icon name="back" /> Geri</a><button class="btn primary" onclick="window.print()"><x-icon name="print" /> Yazdır</button></div>
<main class="print-poster">
<img class="print-logo" src="{{ asset('assets/brand/mackbear-logo.png') }}?v=2" alt="Mackbear Coffee Co.">
<span class="print-branch">{{ $branch->name }}</span>
<h1>Her kahvede<br>bir damga kazan.</h1>
<div class="print-qr"><canvas data-qr="{{ $branch->qrUrl() }}"></canvas></div>
<p>Telefonunun kamerasıyla QR kodu okut.<br>Mackbear hesabına giriş yap veya hemen kayıt ol.</p>
<div class="print-footer">Damgalarını topla, ikramın Mackbear'den olsun.</div>
</main>
<script src="{{ asset('assets/vendor/qrcode.js') }}" defer></script>
<script src="{{ asset('assets/js/qr.js') }}?v=2" defer></script>
</body>
</html>
