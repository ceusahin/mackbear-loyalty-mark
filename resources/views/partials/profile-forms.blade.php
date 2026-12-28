<div class="profile-forms">
    <section class="surface panel-card">
        <h2>Kişisel bilgiler</h2>
        <p class="muted">Hesap bilgilerini buradan düzenleyebilirsin.</p>
        <form method="POST" action="{{ route('profile.update') }}" class="form-stack">
            @csrf
            <div class="form-grid">
                <label class="field"><span>Ad</span><input name="first_name" value="{{ old('first_name', auth()->user()->first_name) }}" maxlength="80" autocomplete="given-name" required></label>
                <label class="field"><span>Soyad</span><input name="last_name" value="{{ old('last_name', auth()->user()->last_name) }}" maxlength="80" autocomplete="family-name" required></label>
            </div>
            <label class="field"><span>Kullanıcı adı</span><input name="username" value="{{ old('username', auth()->user()->username) }}" minlength="3" maxlength="30" autocomplete="username" autocapitalize="none" required></label>
            <label class="field"><span>E-posta <em>(isteğe bağlı)</em></span><input type="email" name="email" value="{{ old('email', auth()->user()->email) }}" autocomplete="email" autocapitalize="none" spellcheck="false" maxlength="255" placeholder="ad@ornek.com"></label>
            <button class="btn primary" type="submit">Değişiklikleri kaydet</button>
        </form>
    </section>
    <section class="surface panel-card">
        <h2>Şifre değiştir</h2>
        <p class="muted">Şifren en az 8 karakter olmalı.</p>
        <form method="POST" action="{{ route('profile.password') }}" class="form-stack">
            @csrf
            <label class="field"><span>Mevcut şifre</span><input type="password" name="current_password" autocomplete="current-password" required></label>
            <label class="field"><span>Yeni şifre</span><input type="password" name="password" autocomplete="new-password" minlength="8" maxlength="72" required></label>
            <label class="field"><span>Yeni şifre tekrar</span><input type="password" name="password_confirmation" autocomplete="new-password" minlength="8" maxlength="72" required></label>
            <button class="btn outline" type="submit">Şifreyi güncelle</button>
        </form>
    </section>
</div>
