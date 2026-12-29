@extends('layouts.base')
@section('body', 'panel-body')
@section('content')
<div class="panel-shell">
    <aside class="sidebar" id="sidebar">
        <a class="sidebar-logo" href="{{ route('panel.dashboard') }}"><img src="{{ asset('assets/brand/mackbear-logo.png') }}?v=2" alt="Mackbear Coffee Co."></a>
        <div class="sidebar-label">{{ auth()->user()->isMainAdmin() ? 'KURUMSAL YÖNETİM' : 'ŞUBE YÖNETİMİ' }}</div>
        <nav aria-label="Yönetim menüsü">
            @unless(request()->attributes->get('initial_database_setup'))
            <a href="{{ route('panel.dashboard') }}" class="{{ request()->routeIs('panel.dashboard') ? 'active' : '' }}"><x-icon name="grid" /> Genel bakış</a>
            <a href="{{ route('panel.transactions') }}" class="{{ request()->routeIs('panel.transactions') ? 'active' : '' }}"><x-icon name="list" /> İşlem geçmişi</a>
            @if (auth()->user()->isAdmin())
                <a href="{{ route('panel.branches') }}" class="{{ request()->routeIs('panel.branches*') ? 'active' : '' }}"><x-icon name="store" /> Şubeler ve QR kodlar</a>
                <a href="{{ route('panel.customers') }}" class="{{ request()->routeIs('panel.customers') ? 'active' : '' }}"><x-icon name="users" /> Müşteriler</a>
                <a href="{{ route('panel.staff') }}" class="{{ request()->routeIs('panel.staff') ? 'active' : '' }}"><x-icon name="shield" /> Çalışanlar</a>
                <a href="{{ route('panel.settings') }}" class="{{ request()->routeIs('panel.settings') ? 'active' : '' }}"><x-icon name="settings" /> Sadakat ayarları</a>
            @endif
            @endunless
            @if (auth()->user()->isMainAdmin())
                <a href="{{ route('panel.database-migration') }}" class="{{ request()->routeIs('panel.database-migration*') ? 'active' : '' }}"><x-icon name="download" /> Database Migration</a>
            @endif
        </nav>
        <div class="sidebar-bottom">
            <div class="sidebar-user"><span class="avatar">{{ auth()->user()->initials() }}</span><div><strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->isMainAdmin() ? 'Ana yönetici' : auth()->user()->branch?->name.' '.(auth()->user()->isAdmin() ? 'yöneticisi' : 'kasiyeri') }}</small></div></div>
            <a href="{{ route('panel.profile') }}"><x-icon name="user" /> Profil ayarları</a>
            <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit"><x-icon name="logout" /> Çıkış yap</button></form>
        </div>
    </aside>
    <div class="sidebar-backdrop" id="sidebar-backdrop" hidden></div>
    <div class="panel-content">
        <header class="panel-topbar">
            <div class="topbar-left">
                <button type="button" class="icon-button menu-button" id="menu-button" aria-label="Menüyü aç" aria-controls="sidebar"><x-icon name="menu" /></button>
                <span class="topbar-location"><x-icon name="store" /> Mackbear · {{ auth()->user()->isMainAdmin() ? 'Tüm şubeler' : auth()->user()->branch?->name }}</span>
            </div>
            <div class="topbar-right">
                <span class="connection" id="connection"><i></i><span>Bağlanıyor</span></span>
                <button type="button" class="icon-button notification-button" id="pending-button" aria-label="Bekleyen istekleri göster"><x-icon name="bell" /><b id="pending-badge" hidden>0</b></button>
            </div>
        </header>
        <main class="panel-main" id="panel-main">
            @include('partials.alerts')
            @yield('panel')
        </main>
        <template id="panel-skeleton">
            <div class="panel-skeleton" aria-hidden="true">
                <div class="skeleton-heading">
                    <span class="skeleton-line skeleton-kicker"></span>
                    <span class="skeleton-line skeleton-title"></span>
                    <span class="skeleton-line skeleton-copy"></span>
                </div>
                <div class="skeleton-stats">
                    <span class="skeleton-card"></span>
                    <span class="skeleton-card"></span>
                    <span class="skeleton-card"></span>
                    <span class="skeleton-card"></span>
                </div>
                <div class="skeleton-panel">
                    <span class="skeleton-line skeleton-copy"></span>
                    <span class="skeleton-row"></span>
                    <span class="skeleton-row"></span>
                    <span class="skeleton-row"></span>
                    <span class="skeleton-row"></span>
                </div>
            </div>
        </template>
    </div>
</div>

<dialog id="approval-dialog" class="modal approval-modal">
    <div class="modal-body">
        <div class="approval-top">
            <span class="pill"><i class="live-dot"></i><span id="approval-branch"></span></span>
            <span class="queue-count" id="approval-queue"></span>
        </div>
        <h2 id="approval-title">Damga onayı bekleniyor.</h2>
        <p class="muted" id="approval-subtitle">Müşterinin isteğini kontrol ederek işlemi tamamlayın.</p>
        <div class="approval-customer">
            <span class="avatar large" id="approval-initials"></span>
            <div><strong id="approval-name"></strong><span id="approval-username"></span></div>
        </div>
        <dl class="approval-details">
            <div><dt>Mevcut damga</dt><dd id="approval-stamps"></dd></div>
            <div><dt>İşlem</dt><dd id="approval-type"></dd></div>
            <div><dt>İstek zamanı</dt><dd id="approval-time"></dd></div>
        </dl>
        <p class="inline-error" id="approval-error" role="alert" hidden></p>
        <div class="approval-actions">
            <button type="button" class="btn danger-outline" id="approval-reject">Reddet</button>
            <button type="button" class="btn primary" id="approval-approve"><x-icon name="check" /> Onayla</button>
        </div>
        <button type="button" class="text-button full" id="approval-later">Daha sonra göster</button>
    </div>
</dialog>
@endsection

@push('scripts')
<script>
window.PanelConfig = {{ \Illuminate\Support\Js::from([
    'pending' => route('panel.pending'),
    'decide' => url('/api/panel/requests/__ID__'),
    'dashboard' => request()->routeIs('panel.dashboard'),
]) }};
</script>
<script src="{{ asset('assets/vendor/qrcode.js') }}" defer></script>
<script src="{{ asset('assets/js/qr.js') }}?v=2" defer></script>
<script src="{{ asset('assets/js/panel.js') }}?v=8" defer></script>
<script src="{{ asset('assets/js/panel-nav.js') }}?v=2" defer></script>
@endpush
