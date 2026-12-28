<form method="POST" action="{{ $member ? route('panel.staff.update', $member->id) : route('panel.staff.store') }}" class="form-stack staff-form" data-staff-form>
@csrf
<input type="hidden" name="_form" value="{{ $member ? 'staff-'.$member->id : 'new-staff' }}">
<div class="form-grid three">
<label class="field"><span>Ad</span><input name="first_name" value="{{ $member?->first_name }}" maxlength="80" required></label>
<label class="field"><span>Soyad</span><input name="last_name" value="{{ $member?->last_name }}" maxlength="80" required></label>
<label class="field"><span>Kullanıcı adı</span><input name="username" value="{{ $member?->username }}" minlength="3" maxlength="30" autocomplete="off" required></label>
<label class="field"><span>Telefon <em>(isteğe bağlı)</em></span><input type="tel" name="phone" value="{{ $member?->phone }}" placeholder="05XX XXX XX XX"></label>
<label class="field"><span>Yetki</span><select name="role" data-role><option value="cashier" @selected(! $member || $member->role === 'cashier')>Kasiyer</option><option value="admin" @selected($member?->role === 'admin')>Genel yönetici</option></select></label>
<label class="field"><span>Şube</span><select name="branch_id" data-staff-branch><option value="">Şube seçin</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected($member?->branch_id == $b->id)>{{ $b->name }}</option>@endforeach</select></label>
<label class="field"><span>{{ $member ? 'Yeni şifre' : 'Şifre' }} @if($member)<em>(isteğe bağlı)</em>@endif</span><input type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" @required(! $member)></label>
</div>
<div class="form-footer">
@if($member)<label class="check-row"><input type="checkbox" name="is_active" value="1" @checked($member->is_active)><span>Hesap aktif</span></label>@else<span></span>@endif
<button class="btn primary" type="submit">{{ $member ? 'Değişiklikleri kaydet' : 'Çalışanı oluştur' }}</button>
</div>
</form>
