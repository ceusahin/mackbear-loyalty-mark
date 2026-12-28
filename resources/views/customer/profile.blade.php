@extends('layouts.customer')
@section('title', 'Profilim')
@section('customer')
@php
    $user = auth()->user();
    $infoErrors = $errors->hasAny(['first_name', 'last_name', 'username', 'email']);
    $passwordErrors = $errors->hasAny(['current_password', 'password', 'password_confirmation']);
@endphp
<div class="account-page">
    <section class="account-heading">
        <h1>Profilim</h1>
        <p>Üyeliğin ve hesap bilgilerin bir arada.</p>
    </section>

    <section class="account-member" aria-label="Üyelik bilgilerim">
        <img class="account-member-logo" src="{{ asset('assets/brand/mackbear-round-light.png') }}?v=3" alt="">
        <div class="account-member-top">
            <span class="account-member-badge"><img src="{{ asset('assets/brand/mackbear-bear-light.png') }}?v=1" alt="" width="35" height="22"> MACKBEAR CLUB</span>
            @if ($user->created_at)
                <span class="account-member-since">Üyelik: {{ $user->created_at->locale('tr')->translatedFormat('F Y') }}</span>
            @endif
        </div>
        <div class="account-identity">
            <span class="account-avatar" aria-hidden="true">{{ $user->initials() }}</span>
            <div class="account-identity-copy">
                <h2>{{ $user->name }}</h2>
                <p>{{ '@'.$user->username }}</p>
            </div>
        </div>
        <div class="account-stats">
            <a href="{{ route('customer.stamps', ['from' => 'profile']) }}"><strong>{{ $user->stamps }}</strong><span>Mevcut damga</span></a>
            <a href="{{ route('customer.history', ['from' => 'profile']) }}"><strong>{{ $totalStamps }}</strong><span>Toplam damga</span></a>
            <a href="{{ route('customer.history', ['from' => 'profile']) }}"><strong>{{ $totalRewards }}</strong><span>Kullanılan ödül</span></a>
        </div>
    </section>

    <section class="account-section" aria-labelledby="account-settings-title">
        <h2 id="account-settings-title">Hesap ayarları</h2>
        <div class="account-group">
            <details class="account-editor" id="profile-info" @if($infoErrors) open @endif>
                <summary class="account-row">
                    <span class="account-row-icon"><x-icon name="user" /></span>
                    <span class="account-row-copy"><strong>Kişisel bilgiler</strong><small>Ad, soyad, kullanıcı adı ve e-posta</small></span>
                    <x-icon name="down" class="icon account-chevron" />
                </summary>
                <div class="account-editor-content">
                    <form method="POST" action="{{ route('profile.update') }}" class="form-stack">
                        @csrf
                        <div class="form-grid">
                            <label class="field"><span>Ad</span><input name="first_name" value="{{ old('first_name', $user->first_name) }}" maxlength="80" autocomplete="given-name" required @error('first_name') aria-invalid="true" @enderror></label>
                            <label class="field"><span>Soyad</span><input name="last_name" value="{{ old('last_name', $user->last_name) }}" maxlength="80" autocomplete="family-name" required @error('last_name') aria-invalid="true" @enderror></label>
                        </div>
                        <label class="field"><span>Kullanıcı adı</span><input name="username" value="{{ old('username', $user->username) }}" minlength="3" maxlength="30" autocomplete="username" autocapitalize="none" required @error('username') aria-invalid="true" @enderror></label>
                        <label class="field"><span>E-posta <em>(isteğe bağlı)</em></span><input type="email" name="email" value="{{ old('email', $user->email) }}" autocomplete="email" autocapitalize="none" spellcheck="false" maxlength="255" placeholder="ad@ornek.com" @error('email') aria-invalid="true" @enderror></label>
                        <div class="account-form-actions">
                            <button class="btn outline" type="button" data-profile-cancel hidden>Vazgeç</button>
                            <button class="btn primary" type="submit"><x-icon name="check" /> Değişiklikleri kaydet</button>
                        </div>
                    </form>
                </div>
            </details>

            <details class="account-editor" id="profile-default-branch" @if($errors->has('default_branch_id')) open @endif>
                <summary class="account-row">
                    <span class="account-row-icon"><x-icon name="store" /></span>
                    <span class="account-row-copy"><strong>Varsayılan şube</strong><small>{{ $defaultBranch ? $defaultBranch->name.' · Ana ekranda gösterilen kart' : 'Ana ekranda gösterilecek şubeyi seç' }}</small></span>
                    <x-icon name="down" class="icon account-chevron" />
                </summary>
                <div class="account-editor-content">
                    <p class="account-form-note">Ana ekranda seçtiğin şubenin damga kartı gösterilir.</p>
                    <form method="POST" action="{{ route('customer.profile.default-branch') }}" class="form-stack">
                        @csrf
                        <div class="field">
                            <label for="profile-field-default-branch">Şube</label>
                            <select id="profile-field-default-branch" name="default_branch_id" required @error('default_branch_id') aria-invalid="true" @enderror>
                                @if(! $defaultBranch || ! $defaultBranch->is_active)
                                    <option value="">Şube seç</option>
                                @endif
                                @foreach($availableBranches as $availableBranch)
                                    <option value="{{ $availableBranch->id }}" @selected($defaultBranch?->id === $availableBranch->id)>{{ $availableBranch->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="account-form-actions">
                            <button class="btn outline" type="button" data-profile-cancel hidden>Vazgeç</button>
                            <button class="btn primary" type="submit"><x-icon name="check" /> Şubeyi kaydet</button>
                        </div>
                    </form>
                </div>
            </details>

            <details class="account-editor" id="profile-password" @if($passwordErrors) open @endif>
                <summary class="account-row">
                    <span class="account-row-icon"><x-icon name="shield" /></span>
                    <span class="account-row-copy"><strong>Şifre değiştir</strong><small>Hesabının güvenliğini güncel tut</small></span>
                    <x-icon name="down" class="icon account-chevron" />
                </summary>
                <div class="account-editor-content">
                    <p class="account-form-note">Yeni şifren en az 8 karakter olmalı. Şifreni değiştirdiğinde diğer cihazlardaki oturumların kapatılır.</p>
                    <form method="POST" action="{{ route('profile.password') }}" class="form-stack">
                        @csrf
                        @foreach (['current_password' => 'Mevcut şifre', 'password' => 'Yeni şifre', 'password_confirmation' => 'Yeni şifre tekrar'] as $field => $label)
                            <div class="field">
                                <label for="profile-field-{{ $field }}">{{ $label }}</label>
                                <div class="password-wrap">
                                    <input id="profile-field-{{ $field }}" type="password" name="{{ $field }}" autocomplete="{{ $field === 'current_password' ? 'current-password' : 'new-password' }}" @if($field !== 'current_password') minlength="8" maxlength="72" @endif required @error($field) aria-invalid="true" @enderror>
                                    <button type="button" class="password-toggle" data-toggle-password aria-label="Şifreyi göster"><x-icon name="eye" /></button>
                                </div>
                            </div>
                        @endforeach
                        <div class="account-form-actions">
                            <button class="btn outline" type="button" data-profile-cancel hidden>Vazgeç</button>
                            <button class="btn primary" type="submit"><x-icon name="check" /> Şifreyi güncelle</button>
                        </div>
                    </form>
                </div>
            </details>

            <a class="account-row" href="{{ route('customer.history', ['from' => 'profile']) }}">
                <span class="account-row-icon"><x-icon name="clock" /></span>
                <span class="account-row-copy"><strong>İşlem geçmişim</strong><small>Topladığın damgalar ve kullandığın ödüller</small></span>
                <x-icon name="arrow" class="icon account-chevron" />
            </a>
        </div>
    </section>

    <section class="account-section" aria-labelledby="account-general-title">
        <h2 id="account-general-title">Uygulama ve gizlilik</h2>
        <div class="account-group">
            <button type="button" class="account-row" data-install>
                <span class="account-row-icon"><x-icon name="download" /></span>
                <span class="account-row-copy"><strong>Uygulamayı yükle</strong><small>Mackbear Club'ı ana ekranına ekle</small></span>
                <x-icon name="arrow" class="icon account-chevron" />
            </button>
            <a class="account-row" href="{{ route('privacy') }}">
                <span class="account-row-icon"><x-icon name="list" /></span>
                <span class="account-row-copy"><strong>KVKK Aydınlatma Metni</strong><small>Kişisel verilerinin kullanımı hakkında bilgi</small></span>
                <x-icon name="arrow" class="icon account-chevron" />
            </a>
        </div>
    </section>

    <div class="account-footer">
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="account-logout" type="submit"><x-icon name="logout" /> Çıkış yap</button>
        </form>
        <p>Mackbear Coffee Co.</p>
    </div>
</div>
@endsection

@push('head')
<link rel="stylesheet" href="{{ asset('assets/css/profile.css') }}?v=2">
@endpush

@push('scripts')
<script src="{{ asset('assets/js/profile.js') }}?v=1" defer></script>
@endpush
