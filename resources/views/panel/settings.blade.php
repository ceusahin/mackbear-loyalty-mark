@extends('layouts.panel')
@section('title', 'Sadakat Ayarları')
@section('panel')
<div class="page-heading">
<div><span class="eyebrow">PROGRAM YÖNETİMİ</span><h1>Sadakat ayarları</h1><p class="muted">{{ $branch ? $branch->name.' şubesinin damga ve ödül kurallarını düzenleyin.' : 'Yeni şubeler ve kendi ayarını tanımlamamış şubeler için varsayılan kuralları düzenleyin.' }}</p></div>
@if(auth()->user()->isMainAdmin())
<div class="heading-actions">
<form method="GET" action="{{ route('panel.settings') }}">
<select name="branch" aria-label="Ayarlanacak şube" data-autosubmit>
<option value="">Genel varsayılanlar</option>
@foreach($branches as $b)<option value="{{ $b->id }}" @selected($branch?->id === $b->id)>{{ $b->name }}</option>@endforeach
</select>
<noscript><button class="btn outline" type="submit">Göster</button></noscript>
</form>
</div>
@endif
</div>

@if(auth()->user()->isMainAdmin() && ! $branch)
<section class="surface panel-card flush">
<div class="section-heading padded"><h2>Şubelerin ayarları</h2></div>
<div class="table-wrap"><table>
<thead><tr><th>Şube</th><th>Damga hedefi</th><th>Ödül</th><th>İstek süresi</th><th>Bekleme süresi</th><th></th></tr></thead>
<tbody>
@foreach($branches as $b)
@php($item = $branchSettings[$b->id])
<tr>
<td><strong>{{ $b->name }}</strong></td>
<td>{{ $item->stamp_goal }}</td>
<td>{{ $item->reward_name }}</td>
<td>{{ $item->request_ttl_minutes }} dk</td>
<td>{{ $item->cooldown_seconds }} sn</td>
<td><a class="text-button" href="{{ route('panel.settings', ['branch' => $b->id]) }}">Düzenle</a></td>
</tr>
@endforeach
</tbody>
</table></div>
</section>
@endif

<section class="surface panel-card settings-card @if(auth()->user()->isMainAdmin() && ! $branch) mt @endif">
<h2>{{ $branch ? $branch->name.' · Damga ve ödül kuralları' : 'Genel varsayılan kurallar' }}</h2>
<form method="POST" action="{{ route('panel.settings.save') }}" class="form-stack mt">
@csrf
@if($branch)<input type="hidden" name="branch_id" value="{{ $branch->id }}">@endif
<div class="form-grid">
<label class="field"><span>Ödül için gereken damga</span><input type="number" name="stamp_goal" min="2" max="20" value="{{ old('stamp_goal', $settings->stamp_goal) }}" required></label>
<label class="field"><span>Ödül adı</span><input name="reward_name" maxlength="120" value="{{ old('reward_name', $settings->reward_name) }}" required></label>
<label class="field"><span>Onay isteğinin geçerlilik süresi (dakika)</span><input type="number" name="request_ttl_minutes" min="1" max="30" value="{{ old('request_ttl_minutes', $settings->request_ttl_minutes) }}" required></label>
<label class="field"><span>İki damga arasındaki bekleme süresi (saniye)</span><input type="number" name="cooldown_seconds" min="0" max="3600" value="{{ old('cooldown_seconds', $settings->cooldown_seconds) }}" required><small>Bekleme süresini kaldırmak için 0 girin.</small></label>
</div>
@if(auth()->user()->isMainAdmin() && ! $branch)
<label class="check-row"><input type="checkbox" name="apply_to_all" value="1"><span>Bu ayarları mevcut tüm şubelere de uygula</span></label>
@endif
<div><button class="btn primary" type="submit">Ayarları kaydet</button></div>
</form>
</section>

@if($branch)
<section class="surface panel-card mt">
<h2>{{ $branch->name }} şube bilgileri</h2>
<p class="muted">Şube adı, adres, iletişim bilgileri, çalışma saatleri ve QR kodu şube sayfasından düzenlenir.</p>
<a class="btn outline mt" href="{{ route('panel.branches', auth()->user()->isMainAdmin() ? ['branch' => $branch->id] : []) }}">Şube bilgilerine git</a>
</section>
@endif

<section class="surface panel-card flush mt">
<div class="section-heading padded"><h2>Yönetim kayıtları</h2></div>
<div class="table-wrap"><table><thead><tr><th>Tarih</th><th>Yönetici</th><th>İşlem</th></tr></thead><tbody>
@forelse($logs as $log)
<tr><td class="nowrap">{{ $log->created_at->format('d.m.Y H:i') }}</td><td>{{ $log->actor?->name ?? 'Sistem' }}</td><td>{{ $log->description }}</td></tr>
@empty
<tr><td colspan="3"><div class="empty compact"><p>Henüz yönetim kaydı yok.</p></div></td></tr>
@endforelse
</tbody></table></div>
@include('partials.pagination', ['paginator' => $logs])
</section>
@endsection
