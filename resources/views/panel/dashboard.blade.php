@extends('layouts.panel')
@section('title', 'Genel Bakış')
@section('panel')
<div class="page-heading">
    <div><span class="eyebrow">{{ now()->locale('tr')->translatedFormat('d F Y, l') }}</span><h1>Genel bakış</h1><p class="muted">Hoş geldiniz, {{ auth()->user()->first_name }}. Kasa ekranınız yeni istekleri otomatik olarak gösterir.</p></div>
    <div class="heading-actions">
        <button type="button" class="btn outline" id="test-popup-button" data-branch="{{ auth()->user()->branch?->name ?? 'Serdivan' }}"><x-icon name="qr" /><span>Test popup gönder</span></button>
        <button type="button" class="btn outline" id="sound-button"><x-icon name="bell" /><span>Sesi aç</span></button>
        @if(auth()->user()->isAdmin())
        <form method="GET" action="{{ route('panel.dashboard') }}">
            <select name="branch" aria-label="Şube filtresi" data-autosubmit>
                <option value="">Tüm şubeler</option>
                @foreach($branches as $b)<option value="{{ $b->id }}" @selected(request('branch') == $b->id)>{{ $b->name }}</option>@endforeach
            </select>
        </form>
        @endif
    </div>
</div>

<div class="dashboard-overview">
    <div class="stats-grid">
        <div class="stat-card featured"><div><span>Bugünkü damgalar</span><x-icon name="coffee" /></div><strong>{{ $stats['stamps'] }}</strong><small>Onaylanan damga işlemleri</small></div>
        <div class="stat-card"><div><span>Bugünkü ödüller</span><x-icon name="gift" /></div><strong>{{ $stats['rewards'] }}</strong><small>Teslim edilen ikramlar</small></div>
    </div>

    <section class="surface panel-card pending-card">
        <div class="section-heading"><div><h2>Onay bekleyen istekler</h2><p class="muted small">Müşteriler QR kodu okuttuğunda istekleri burada görünür.</p></div><span class="badge">Canlı</span></div>
        <div id="pending-list"><div class="empty compact"><x-icon name="qr" /><strong>Bekleyen istek yok</strong><p>Yeni müşteri istekleri otomatik olarak açılır.</p></div></div>
    </section>
</div>

<section class="surface panel-card flush dashboard-transactions">
    <div class="section-heading padded"><h2>Son işlemler</h2><a href="{{ route('panel.transactions') }}">Tümünü gör <x-icon name="arrow" /></a></div>
    @include('partials.transactions-table')
</section>
@endsection
