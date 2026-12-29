<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#e8dfd0">
    <meta name="description" content="Mackbear Coffee Co. dijital sadakat kartı. Serdivan ve Çark şubelerinde damga toplayın.">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="Mackbear Club">
    <meta name="application-name" content="Mackbear Club">
    <title>@yield('title', 'Sadakat Kartı') | Mackbear Club</title>
    <link rel="manifest" href="{{ url('/manifest.webmanifest') }}?v=3">
    <script>
        if (['standalone', 'fullscreen', 'minimal-ui', 'window-controls-overlay'].some(mode => window.matchMedia('(display-mode: ' + mode + ')').matches) || window.navigator.standalone === true) {
            document.documentElement.classList.add('pwa-app');
        }
    </script>
    <link rel="icon" type="image/png" href="{{ asset('assets/brand/favicon.png') }}?v=2">
    <link rel="apple-touch-icon" href="{{ asset('assets/brand/apple-touch-icon.png') }}?v=2">
    <link rel="stylesheet" href="{{ asset('assets/css/fonts.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/app.css') }}?v=31">
    @stack('head')
</head>
<body class="@yield('body')">
    @yield('content')
    <div id="toast" class="toast" role="status" aria-live="polite" hidden></div>

    <dialog id="install-dialog" class="modal small-modal">
        <div class="modal-body text-center">
            <button type="button" class="icon-button modal-close" data-close aria-label="Kapat"><x-icon name="close" /></button>
            <img class="install-icon" src="{{ asset('assets/brand/icon-192.png') }}?v=2" alt="">
            <h2>Mackbear Club</h2>
            <p class="muted" id="install-description">Mackbear Club uygulamasını telefonunun ana ekranına ekleyerek sadakat kartına hızlıca ulaşabilirsin.</p>
            <div id="ios-instructions" class="install-steps" hidden>
                <p><b>1.</b> Safari'de <b>Paylaş</b> düğmesine dokun.</p>
                <p><b>2.</b> <b>Ana Ekrana Ekle</b> seçeneğini seç.</p>
                <p><b>3.</b> Ana ekrandaki Mackbear Club uygulamasını aç.</p>
            </div>
            <button type="button" class="btn primary full" data-close>Anladım</button>
        </div>
    </dialog>

    <script>
        window.Mackbear = {{ \Illuminate\Support\Js::from([
            'base' => url('/'),
            'login' => route('login'),
            'register' => route('register'),
            'panelLogin' => route('panel.login'),
            'customer' => ! request()->attributes->get('initial_database_setup') && auth()->check() && auth()->user()->role === 'customer',
            'persist' => route('customer.persist'),
            'decoder' => asset('assets/vendor/jsQR.js'),
        ]) }};
    </script>
    <script src="{{ asset('assets/js/app.js') }}?v=4" defer></script>
    <script src="{{ asset('assets/js/page-transition.js') }}?v=4" defer></script>
    @stack('scripts')
</body>
</html>
