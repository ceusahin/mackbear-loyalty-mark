@extends('layouts.panel')
@section('title', 'Şubeler ve QR Kodlar')
@section('panel')
<div class="page-heading">
    <div>
        <span class="eyebrow">{{ auth()->user()->isMainAdmin() ? 'MACKBEAR ŞUBELERİ' : auth()->user()->branch?->name.' ŞUBESİ' }}</span>
        <h1>{{ auth()->user()->isMainAdmin() ? 'Şubeler ve QR kodlar' : 'Şube ve QR kod' }}</h1>
        <p class="muted">Şubenin QR kodunu yazdırarak kasanın görünen bir yerine yerleştirin.</p>
    </div>
    <div class="heading-actions">
        @include('panel.partials.branch-filter', ['branches' => $allBranches, 'standalone' => true, 'action' => route('panel.branches')])
    </div>
</div>

<div class="branches-grid">
@foreach($branches as $b)
<section class="surface branch-card">
    <div class="branch-card-head"><div><h2>Mackbear {{ $b->name }}</h2><p class="muted small">{{ $b->address }}</p></div><span class="badge {{ $b->is_active ? '' : 'muted-badge' }}">{{ $b->is_active ? 'Aktif' : 'Pasif' }}</span></div>
    <div class="qr-display"><canvas data-qr="{{ $b->qrUrl() }}" aria-label="{{ $b->name }} QR kodu"></canvas></div>
    <a class="qr-link" href="{{ $b->qrUrl() }}" target="_blank" rel="noopener">{{ $b->qrUrl() }}</a>
    <div class="branch-actions">
        <a class="btn primary" href="{{ route('panel.branches.print', $b->id) }}"><x-icon name="print" /> Yazdır</a>
        <button type="button" class="btn outline" data-download-qr="mackbear-{{ $b->slug }}-qr.png"><x-icon name="download" /> PNG indir</button>
    </div>
    @if(auth()->user()->isAdmin())
    <details class="manage-details">
        <summary>Şubeyi düzenle <x-icon name="down" /></summary>
        <form method="POST" action="{{ route('panel.branches.update', $b->id) }}" class="form-stack">
            @csrf
            <label class="field"><span>Şube adı</span><input name="name" value="{{ $b->name }}" maxlength="100" required></label>
            <label class="field"><span>Adres</span><input name="address" value="{{ $b->address }}" maxlength="255"></label>
            @include('panel.partials.branch-contact-fields', ['branch' => $b])
            @if(auth()->user()->isMainAdmin())
            <label class="check-row"><input type="checkbox" name="is_active" value="1" @checked($b->is_active)><span>Şube aktif</span></label>
            @endif
            <button class="btn primary" type="submit">Kaydet</button>
        </form>
        <a class="btn outline full mt" href="{{ route('panel.settings', auth()->user()->isMainAdmin() ? ['branch' => $b->id] : []) }}">Sadakat ayarları</a>
        <form method="POST" action="{{ route('panel.branches.qr', $b->id) }}" data-confirm="QR kod yenilenirse bu şubedeki eski kodlar geçersiz olur. Devam edilsin mi?" class="mt">
            @csrf<button type="submit" class="btn danger-outline full">QR kodu yenile</button>
        </form>
    </details>
    @endif
</section>
@endforeach

@if(auth()->user()->isMainAdmin())
<section class="surface branch-card new-branch">
    <span class="context-icon"><x-icon name="plus" /></span>
    <h2>Yeni şube ekle</h2>
    <p class="muted">Yeni şube için otomatik olarak özel bir QR kod oluşturulur.</p>
    <form method="POST" action="{{ route('panel.branches.store') }}" class="form-stack">
        @csrf
        <label class="field"><span>Şube adı</span><input name="name" maxlength="100" required></label>
        <label class="field"><span>Adres</span><input name="address" maxlength="255"></label>
        @include('panel.partials.branch-contact-fields', ['branch' => null])
        <button class="btn primary" type="submit"><x-icon name="plus" /> Şube ekle</button>
    </form>
</section>
@endif
</div>
@endsection
