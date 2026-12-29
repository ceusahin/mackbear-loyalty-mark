@extends('layouts.panel')
@section('title', 'Sadakat Ayarları')
@section('panel')
<div class="page-heading">
<div><span class="eyebrow">PROGRAM YÖNETİMİ</span><h1>Sadakat ayarları</h1><p class="muted">Müşteriler tüm şubelerde tek bir ortak damga kartı kullanır. Bu kurallar bütün şubelerde geçerlidir.</p></div>
</div>

<section class="surface panel-card settings-card">
<h2>Ortak damga ve ödül kuralları</h2>
@unless(auth()->user()->isMainAdmin())
<p class="muted small">Ortak kart ayarlarını ana yönetici düzenler.</p>
@endunless
<form method="POST" action="{{ route('panel.settings.save') }}" class="form-stack mt">
@csrf
<fieldset @disabled(! auth()->user()->isMainAdmin()) style="border: 0; padding: 0; margin: 0; min-width: 0;">
<div class="form-grid">
<label class="field"><span>Ödül için gereken damga</span><input type="number" name="stamp_goal" min="2" max="20" value="{{ old('stamp_goal', $settings->stamp_goal) }}" required></label>
<label class="field"><span>Başlangıç damgası</span><input type="number" name="starting_stamps" min="0" max="{{ max(0, (int) $settings->stamp_goal - 1) }}" value="{{ old('starting_stamps', $settings->starting_stamps) }}" required><small>Yeni hesaplar ve ödülünü kullanan kartlar bu kadar damgayla başlar. Başlangıç damgasını kaldırmak için 0 girin.</small></label>
<label class="field"><span>Ödül adı</span><input name="reward_name" maxlength="120" value="{{ old('reward_name', $settings->reward_name) }}" required></label>
<label class="field"><span>Onay isteğinin geçerlilik süresi (dakika)</span><input type="number" name="request_ttl_minutes" min="1" max="30" value="{{ old('request_ttl_minutes', $settings->request_ttl_minutes) }}" required></label>
<label class="field"><span>İki damga arasındaki bekleme süresi (saniye)</span><input type="number" name="cooldown_seconds" min="0" max="3600" value="{{ old('cooldown_seconds', $settings->cooldown_seconds) }}" required><small>Bekleme süresini kaldırmak için 0 girin.</small></label>
</div>
</fieldset>
@if(auth()->user()->isMainAdmin())
<div><button class="btn primary" type="submit">Ayarları kaydet</button></div>
@endif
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
