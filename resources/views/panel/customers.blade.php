@extends('layouts.panel')
@section('title', 'Müşteriler')
@section('panel')
<div class="page-heading"><div><span class="eyebrow">MACKBEAR CLUB</span><h1>Müşteriler</h1><p class="muted">{{ auth()->user()->isMainAdmin() ? 'Tüm müşterileri ve ortak damga kartlarını yönetin.' : auth()->user()->branch?->name.' şubesindeki müşterileri ve damgalarını yönetin.' }}</p></div></div>

<details class="surface panel-card create-details" @if($errors->has('username')) open @endif>
<summary class="btn outline"><x-icon name="plus" /> Şubeye müşteri ekle</summary>
<form method="POST" action="{{ route('panel.customers.attach') }}" class="form-stack mt">
@csrf
<p class="muted small">Kayıtlı bir müşteriyi kullanıcı adıyla şubeye ekleyerek damgalarını düzenleyebilirsiniz.</p>
<div class="form-grid">
<label class="field"><span>Kullanıcı adı</span><input name="username" maxlength="40" autocomplete="off" required></label>
@if(auth()->user()->isMainAdmin())
<label class="field"><span>Şube</span><select name="branch_id" required>
<option value="">Şube seçin</option>
@foreach($branches as $b)<option value="{{ $b->id }}" @selected((int) $branchId === (int) $b->id)>{{ $b->name }}</option>@endforeach
</select></label>
@else
<input type="hidden" name="branch_id" value="{{ auth()->user()->branch_id }}">
@endif
</div>
<div><button class="btn primary" type="submit">Şubeye ekle</button></div>
</form>
</details>

<section class="surface panel-card flush">
<form class="filters" method="GET">
<label class="field grow"><span>Müşteri ara</span><input name="q" value="{{ request('q') }}" placeholder="Ad, kullanıcı adı veya e-posta"></label>
@include('panel.partials.branch-filter', ['branches' => $branches])
<button class="btn primary" type="submit"><x-icon name="search" /> Ara</button>
@if(request('q') || request('branch'))<a class="btn outline" href="{{ route('panel.customers') }}">Temizle</a>@endif
</form>
<div class="table-wrap"><table>
<thead><tr><th>Müşteri</th><th>E-posta</th><th>Damga</th><th>Kayıt tarihi</th><th>Durum</th><th>Yönetim</th></tr></thead>
<tbody>
@forelse($customers as $c)
<tr>
<td><div class="table-user"><span class="avatar small">{{ $c->initials() }}</span><div><strong>{{ $c->name }}</strong><small>{{ '@'.$c->username }}</small></div></div></td>
<td class="nowrap">{{ $c->email ?? '—' }}</td>
<td>
<strong>{{ (int) $c->stamps }}</strong>
</td>
<td class="nowrap">{{ $c->created_at->format('d.m.Y') }}</td>
<td><span class="badge {{ $c->is_active ? '' : 'muted-badge' }}">{{ $c->is_active ? 'Aktif' : 'Pasif' }}</span></td>
<td><details class="row-details"><summary class="text-button">Düzenle</summary>
<div class="customer-manage">
@php($adjustmentCard = $c->branchStamps->first())
@if($adjustmentCard || (auth()->user()->isMainAdmin() && $branches->isNotEmpty()))
<form method="POST" action="{{ route('panel.customers.stamps', $c->id) }}" class="stamp-adjust-form">
@csrf
@if($adjustmentCard)
<input type="hidden" name="branch_id" value="{{ $adjustmentCard->branch_id }}">
@else
<label class="field"><span>İşlemin kaydedileceği şube</span><select name="branch_id" required>
@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
</select></label>
@endif
<input type="hidden" name="current_stamps" value="{{ (int) $c->stamps }}">
<strong>Ortak damga kartı</strong>
<label class="field"><span>Yeni damga sayısı</span><input type="number" name="stamps" min="0" max="{{ max((int) $c->stamps, (int) $defaultSettings->stamp_goal) }}" value="{{ (int) $c->stamps }}" required></label>
<label class="field"><span>Düzeltme nedeni</span><input name="reason" minlength="3" maxlength="200" placeholder="Örn. eksik verilen damga" required></label>
<button class="btn primary small" type="submit">Damgaları güncelle</button>
</form>
@endif
@if(auth()->user()->isMainAdmin())
<form method="POST" action="{{ route('panel.customers.update', $c->id) }}" class="inline-form">@csrf<input type="hidden" name="action" value="password"><input type="password" name="password" minlength="8" maxlength="72" placeholder="Yeni şifre" aria-label="Yeni şifre" autocomplete="new-password" required><button class="btn outline small">Şifreyi sıfırla</button></form>
<form method="POST" action="{{ route('panel.customers.update', $c->id) }}" data-confirm="Müşterinin hesap durumu değiştirilsin mi?">@csrf<input type="hidden" name="action" value="toggle"><button class="btn danger-outline small" type="submit">{{ $c->is_active ? 'Hesabı pasifleştir' : 'Hesabı etkinleştir' }}</button></form>
@endif
</div></details></td>
</tr>
@empty
<tr><td colspan="6"><div class="empty compact"><x-icon name="users" /><strong>Müşteri bulunamadı</strong></div></td></tr>
@endforelse
</tbody></table></div>
@include('partials.pagination', ['paginator' => $customers])
</section>
@endsection
