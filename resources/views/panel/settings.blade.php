@extends('layouts.panel')
@section('title', 'Sadakat Ayarları')
@section('panel')
<div class="page-heading"><div><span class="eyebrow">PROGRAM YÖNETİMİ</span><h1>Sadakat ayarları</h1><p class="muted">Bu kurallar tüm Mackbear şubelerinde geçerlidir.</p></div></div>
<section class="surface panel-card settings-card">
<h2>Damga ve ödül kuralları</h2>
<form method="POST" action="{{ route('panel.settings.save') }}" class="form-stack mt">
@csrf
<div class="form-grid">
<label class="field"><span>Ödül için gereken damga</span><input type="number" name="stamp_goal" min="2" max="20" value="{{ old('stamp_goal', $settings->stamp_goal) }}" required></label>
<label class="field"><span>Ödül adı</span><input name="reward_name" maxlength="120" value="{{ old('reward_name', $settings->reward_name) }}" required></label>
<label class="field"><span>Onay isteğinin geçerlilik süresi (dakika)</span><input type="number" name="request_ttl_minutes" min="1" max="30" value="{{ old('request_ttl_minutes', $settings->request_ttl_minutes) }}" required></label>
<label class="field"><span>İki damga arasındaki bekleme süresi (saniye)</span><input type="number" name="cooldown_seconds" min="0" max="3600" value="{{ old('cooldown_seconds', $settings->cooldown_seconds) }}" required><small>Bekleme süresini kaldırmak için 0 girin.</small></label>
</div>
<div><button class="btn primary" type="submit">Ayarları kaydet</button></div>
</form>
</section>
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
