@extends('layouts.base')
@section('body', 'auth-body')
@section('content')
<div class="auth-shell">
    <aside class="auth-visual">
        <a href="{{ route('home') }}" class="auth-logo"><img src="{{ asset('assets/brand/mackbear-logo.png') }}?v=2" alt="Mackbear Coffee Co."></a>
        <div class="auth-visual-content">
            <span class="eyebrow light">MACKBEAR SADAKAT PROGRAMI</span>
            <h1>Her kahve,<br>bir sonraki<br><em>molana yakın.</em></h1>
            <p>Sevdiğin kahveleri iç, damgalarını topla.<br>Mackbear'de her ziyaretin bir karşılığı var.</p>
            <div class="visual-card">
                <div class="visual-card-top">
                    <span>Mackbear Club</span>
                    <img class="visual-card-logo" src="{{ asset('assets/brand/mackbear-round.png') }}?v=3" alt="">
                </div>
                <div class="visual-stamps">
                    @for ($i = 1; $i <= 10; $i++)
                        <span class="{{ $i <= 6 ? 'filled' : '' }}"><img class="stamp-logo" src="{{ asset('assets/brand/mackbear-round.png') }}?v=3" alt=""></span>
                    @endfor
                </div>
                <div class="visual-card-bottom"><span>Serdivan</span><span class="dot-line"></span><span>Çark</span><span class="visual-card-tag">Tek hesap</span></div>
            </div>
        </div>
        <div class="auth-visual-footer">Mackbear Coffee Co. <span>Sakarya</span></div>
    </aside>
    <main class="auth-main">
        <div class="auth-container">
            <a href="{{ route('home') }}" class="mobile-auth-logo"><img src="{{ asset('assets/brand/mackbear-logo.png') }}?v=2" alt="Mackbear Coffee Co."></a>
            @yield('auth')
            <div class="auth-bottom">
                <a href="{{ route('privacy') }}">KVKK Aydınlatma Metni</a>
                <span>·</span>
                @if (request()->routeIs('panel.login'))
                    <a href="{{ route('login') }}">Müşteri girişi</a>
                @else
                    <a href="{{ route('panel.login') }}">Çalışan girişi</a>
                @endif
            </div>
        </div>
    </main>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/register.js') }}?v=4" defer></script>
<script src="{{ asset('assets/js/auth-transition.js') }}?v=1" defer></script>
@endpush
