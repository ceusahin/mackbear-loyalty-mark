@extends('layouts.auth')
@section('title', 'Kayıt Ol')
@section('auth')
    @php
        $initialStep = 0;
        if ($errors->hasAny(['first_name', 'last_name'])) {
            $initialStep = 0;
        } elseif ($errors->hasAny(['username', 'email'])) {
            $initialStep = 1;
        } elseif ($errors->any()) {
            $initialStep = 2;
        }
    @endphp

    <a href="{{ route('login') }}" class="register-back-login"><x-icon name="back" /> <span>Giriş ekranına dön</span></a>

    <div class="pill"><x-icon :name="$branch ? 'pin' : 'coffee'" /> {{ $branch ? 'Mackbear '.$branch->name : 'Mackbear Club' }}</div>
    <h2 class="auth-title">Aramıza hoş geldin.</h2>
    <p class="auth-subtitle">Hesabını oluştur, ilk damganı toplamaya başla.</p>

    <div class="register-progress">
        <div class="register-progress-label">
            <span id="register-step-label">Kişisel bilgiler</span>
            <strong id="register-step-count">{{ $initialStep + 1 }}/3</strong>
        </div>
        <div class="register-progress-track" id="register-progress" role="progressbar" aria-label="Kayıt ilerlemesi" aria-valuemin="1" aria-valuemax="3" aria-valuenow="{{ $initialStep + 1 }}">
            <span style="width: {{ ($initialStep + 1) / 3 * 100 }}%"></span>
        </div>
    </div>

    @include('partials.alerts')

    <form method="POST" action="{{ route('register.submit') }}" class="form-stack auth-form" id="register-form" data-initial-step="{{ $initialStep }}" novalidate>
        @csrf
        <input type="hidden" name="pwa" value="0" data-pwa>

        <div class="register-viewport" id="register-viewport">
            <div class="register-track" id="register-track">
                <fieldset class="register-step" data-title="Kişisel bilgiler">
                    <legend>Seni tanıyalım</legend>
                    <label class="field"><span>Ad</span><input name="first_name" value="{{ old('first_name') }}" autocomplete="given-name" maxlength="80" required></label>
                    <label class="field"><span>Soyad</span><input name="last_name" value="{{ old('last_name') }}" autocomplete="family-name" maxlength="80" required></label>
                </fieldset>

                <fieldset class="register-step" data-title="Hesap bilgileri">
                    <legend>Hesap bilgilerini belirle</legend>
                    <label class="field"><span>Kullanıcı adı</span><input name="username" value="{{ old('username') }}" autocomplete="username" autocapitalize="none" spellcheck="false" pattern="[a-zA-Z][a-zA-Z0-9_.]{2,29}" minlength="3" maxlength="30" placeholder="ornek.kullanici" required><small>Harfle başlayan 3–30 karakter; harf, rakam, nokta veya alt çizgi.</small></label>
                    <label class="field"><span>E-posta <em>(isteğe bağlı)</em></span><input type="email" name="email" value="{{ old('email') }}" autocomplete="email" autocapitalize="none" spellcheck="false" maxlength="255" placeholder="ad@ornek.com"></label>
                </fieldset>

                <fieldset class="register-step" data-title="Şifre ve onay">
                    <legend>Şifreni oluştur</legend>
                    <label class="field"><span>Şifre</span><input type="password" name="password" autocomplete="new-password" minlength="8" maxlength="72" required><small>En az 8 karakter.</small></label>
                    <label class="field"><span>Şifre tekrar</span><input type="password" name="password_confirmation" autocomplete="new-password" minlength="8" maxlength="72" required></label>
                    <label class="check-row"><input type="checkbox" name="privacy" value="1" required @checked(old('privacy'))><span><a href="{{ route('privacy') }}" target="_blank" rel="noopener" data-pwa-privacy>KVKK Aydınlatma Metni</a>'ni okudum.</span></label>
                    <label class="check-row"><input type="checkbox" name="remember" value="1" data-remember @checked(old('remember', true))><span>Beni hatırla</span></label>
                </fieldset>
            </div>
        </div>

        <div class="register-actions">
            <button type="button" class="btn outline large" id="register-prev" hidden><x-icon name="back" /> Önceki</button>
            <button type="button" class="btn primary large register-next" id="register-next">İleri <x-icon name="arrow" /></button>
            <button type="submit" class="btn primary large register-next" id="register-submit" hidden>Hesap oluştur <x-icon name="arrow" /></button>
        </div>
        <noscript><button type="submit" class="btn primary full large">Hesap oluştur</button></noscript>
    </form>
    <p class="center switch-auth">Zaten hesabın var mı? <a href="{{ route('login') }}">Giriş yap</a></p>
@endsection

