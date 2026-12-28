@extends('layouts.auth')
@section('title', $staff ? 'Çalışan Girişi' : 'Giriş Yap')
@section('auth')
    @if ($staff)
        <div class="pill"><x-icon name="shield" /> Çalışan paneli</div>
    @elseif ($branch)
        <div class="pill"><x-icon name="pin" /> Mackbear {{ $branch->name }}</div>
    @else
        <div class="pill"><x-icon name="coffee" /> Mackbear Club</div>
    @endif

    <h2 class="auth-title">{{ $staff ? 'Çalışan girişi' : 'Tekrar hoş geldin.' }}</h2>
    <p class="auth-subtitle">
        @if(request()->attributes->get('initial_database_setup'))
            İlk kurulum için ana yönetici hesabınızla giriş yapın. Veritabanı ve başlangıç hesapları giriş yaptığınızda otomatik oluşturulur.
        @else
            {{ $staff ? 'Kasiyer veya yönetici hesabınla giriş yap. Yetkiler hesaba göre ayrılır.' : 'Dijital sadakat kartına ulaşmak için giriş yap.' }}
        @endif
    </p>
    @if(request()->attributes->get('initial_database_setup') && ! \App\Services\InitialAdmin::credentials())
        <div class="alert error" role="alert">Genel yönetici hesabı henüz tanımlanmamış. Sunucudaki .env dosyasına ADMIN_USERNAME ve ADMIN_PASSWORD değerlerini ekleyin.</div>
    @endif

    @include('partials.alerts')

    <form method="POST" action="{{ route($staff ? 'panel.login.submit' : 'login.submit') }}" class="form-stack auth-form">
        @csrf
        <input type="hidden" name="pwa" value="0" data-pwa>
        <label class="field">
            <span>Kullanıcı adı veya e-posta</span>
            <input name="login" value="{{ old('login') }}" autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="Kullanıcı adını gir" required autofocus>
        </label>
        <label class="field">
            <span>Şifre</span>
            <div class="password-wrap">
                <input type="password" name="password" autocomplete="current-password" placeholder="Şifreni gir" required>
                <button type="button" class="password-toggle" data-toggle-password aria-label="Şifreyi göster"><x-icon name="eye" /></button>
            </div>
        </label>
        <label class="check-row remember-row">
            <input type="checkbox" name="remember" value="1" data-remember @checked(old('remember', ! $staff))>
            <span>Beni hatırla</span>
        </label>
        <p class="pwa-note" data-pwa-note hidden>Bu uygulamada oturumun, çıkış yapana kadar açık kalır.</p>
        <button class="btn primary full large" type="submit">Giriş yap <x-icon name="arrow" /></button>
    </form>

    @unless ($staff)
        <div class="divider"><span>Mackbear'de yeni misin?</span></div>
        <a class="btn outline full large" href="{{ route('register') }}">Kayıt ol</a>
    @endunless
    <p class="help-text center">Şifreni unuttuysan Mackbear şubesindeki çalışanlardan yardım alabilirsin.</p>
@endsection
