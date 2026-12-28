@extends('layouts.panel')
@section('title', 'Müşteriler')
@section('panel')
<div class="page-heading"><div><span class="eyebrow">MACKBEAR CLUB</span><h1>Müşteriler</h1><p class="muted">Sadakat programına kayıtlı müşterileri yönetin.</p></div></div>
<section class="surface panel-card flush">
<form class="filters" method="GET">
<label class="field grow"><span>Müşteri ara</span><input name="q" value="{{ request('q') }}" placeholder="Ad, kullanıcı adı veya telefon"></label>
<button class="btn primary" type="submit"><x-icon name="search" /> Ara</button>
@if(request('q'))<a class="btn outline" href="{{ route('panel.customers') }}">Temizle</a>@endif
</form>
<div class="table-wrap"><table>
<thead><tr><th>Müşteri</th><th>Telefon</th><th>Damga</th><th>Kayıt tarihi</th><th>Durum</th><th>Yönetim</th></tr></thead>
<tbody>
@forelse($customers as $c)
<tr>
<td><div class="table-user"><span class="avatar small">{{ $c->initials() }}</span><div><strong>{{ $c->name }}</strong><small>{{ '@'.$c->username }}</small></div></div></td>
<td class="nowrap">{{ $c->phone ?? '—' }}</td>
<td><strong>{{ $c->stamps }}</strong></td>
<td class="nowrap">{{ $c->created_at->format('d.m.Y') }}</td>
<td><span class="badge {{ $c->is_active ? '' : 'muted-badge' }}">{{ $c->is_active ? 'Aktif' : 'Pasif' }}</span></td>
<td><details class="row-details"><summary class="text-button">Düzenle</summary>
<div class="customer-manage">
<form method="POST" action="{{ route('panel.customers.update', $c->id) }}" class="inline-form">@csrf<input type="hidden" name="action" value="password"><input type="password" name="password" minlength="8" maxlength="72" placeholder="Yeni şifre" aria-label="Yeni şifre" autocomplete="new-password" required><button class="btn outline small">Şifreyi sıfırla</button></form>
<form method="POST" action="{{ route('panel.customers.update', $c->id) }}" data-confirm="Müşterinin hesap durumu değiştirilsin mi?">@csrf<input type="hidden" name="action" value="toggle"><button class="btn danger-outline small">{{ $c->is_active ? 'Hesabı pasifleştir' : 'Hesabı etkinleştir' }}</button></form>
</div></details></td>
</tr>
@empty
<tr><td colspan="6"><div class="empty compact"><x-icon name="users" /><strong>Müşteri bulunamadı</strong></div></td></tr>
@endforelse
</tbody></table></div>
@include('partials.pagination', ['paginator' => $customers])
</section>
@endsection
