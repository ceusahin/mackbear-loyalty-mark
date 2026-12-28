@extends('layouts.customer')
@section('title', 'Damgalarım')
@section('customer')
@if (request()->query('from') === 'profile')
    <a class="back-link" href="{{ route('customer.profile') }}"><x-icon name="back" /> Profil</a>
@endif
<section class="greeting">
    <div>
        <span class="eyebrow">MACKBEAR CLUB</span>
        <h1>Merhaba, {{ auth()->user()->first_name }}.</h1>
        <p class="muted">Bugün kendine güzel bir mola ver.</p>
    </div>
</section>

<button type="button" class="install-banner" data-install>
    <img src="{{ asset('assets/brand/icon-192.png') }}?v=2" alt="">
    <span><strong>Mackbear Club'ı telefonuna ekle</strong><small>Sadakat kartın her zaman elinin altında.</small></span>
    <x-icon name="download" />
</button>

@if (app()->environment(['local', 'testing']) && $branches->isNotEmpty())
<section class="surface manual-request" aria-labelledby="manual-request-title">
    <h2 id="manual-request-title">Bilgisayardan test et</h2>
    <p class="muted small">QR kod okutmadan seçtiğin şubenin paneline damga isteği gönder.</p>
    <div class="manual-request-controls">
        <select id="manual-request-branch" aria-label="Damga isteği gönderilecek şube">
            @foreach ($branches as $b)
                <option value="{{ $b->id }}" @selected($branch && $branch->id === $b->id)>{{ $b->name }}</option>
            @endforeach
        </select>
        <button type="button" class="btn primary" id="manual-request-button">İstek gönder</button>
    </div>
    <p class="inline-error" id="manual-request-error" role="alert" hidden></p>
</section>
@endif

<section class="loyalty-card" aria-labelledby="card-title">
    <div class="loyalty-top">
        <div>
            <span class="card-kicker" id="card-branch">{{ $initial['branch_name'] ? mb_strtoupper($initial['branch_name'], 'UTF-8').' ŞUBESİ' : 'DİJİTAL SADAKAT KARTI' }}</span>
            <h2 id="card-title">Kahve kartım</h2>
        </div>
        <img src="{{ asset('assets/brand/mackbear-round.png') }}?v=3" alt="" class="card-bear">
    </div>
    <div class="stamp-count"><strong id="stamp-count">{{ $initial['stamps'] }}</strong><span id="stamp-goal">/ {{ $initial['goal'] }} damga</span></div>
    <div class="stamp-grid" id="stamp-grid" aria-label="Damga alanları">
        @for ($i = 1; $i <= $initial['goal']; $i++)
            <div class="stamp {{ $i <= $initial['stamps'] ? 'filled' : '' }} {{ $i === $initial['goal'] ? 'final' : '' }}" aria-label="{{ $i }}. damga {{ $i <= $initial['stamps'] ? 'dolu' : 'boş' }}">
                <img class="stamp-logo" src="{{ asset('assets/brand/mackbear-round.png') }}?v=3" alt="">
            </div>
        @endfor
    </div>
    <div class="progress"><span id="stamp-progress" style="width: {{ min(100, $initial['stamps'] / $initial['goal'] * 100) }}%"></span></div>
    <div class="loyalty-bottom">
        <span id="remaining-text">{{ $initial['stamps'] >= $initial['goal'] ? 'Ödülün seni bekliyor!' : 'Ödülüne '.($initial['goal'] - $initial['stamps']).' damga kaldı.' }}</span>
        <x-icon name="gift" />
    </div>
</section>

<section class="reward-card">
    <div class="reward-icon"><x-icon name="gift" /></div>
    <div class="reward-copy">
        <span class="eyebrow">SENİ BEKLEYEN ÖDÜL</span>
        <h3 id="reward-name">{{ $initial['reward_name'] }}</h3>
        <p id="reward-description"><span id="reward-goal">{{ $initial['goal'] }}</span> damga topla, ikramın Mackbear'den olsun.</p>
    </div>
    <button type="button" class="btn primary full" id="redeem-button" data-scan="reward" @if($initial['stamps'] < $initial['goal']) hidden @endif>Ödülümü kullan <x-icon name="arrow" /></button>
    @if (app()->environment(['local', 'testing']) && $branch)
        <button type="button" class="btn outline full" id="manual-reward-button" @if($initial['stamps'] < $initial['goal']) hidden @endif>Ödülü QR kodsuz test et <x-icon name="gift" /></button>
        <p class="inline-error reward-test-error" id="manual-reward-error" role="alert" hidden></p>
    @endif
</section>

@php
    $statsHistoryParams = request()->query('from') === 'profile' ? ['from' => 'profile-stamps'] : [];
@endphp
<section class="mini-stats">
    <a href="{{ route('customer.history', ['type' => 'stamp'] + $statsHistoryParams) }}"><span class="mini-stat-icon"><x-icon name="coffee" /></span><div><strong id="total-stamps">{{ $initial['total_stamps'] }}</strong><small>Toplam damga</small></div><x-icon name="arrow" class="icon mini-stat-arrow" /></a>
    <a href="{{ route('customer.history', ['type' => 'reward'] + $statsHistoryParams) }}"><span class="mini-stat-icon warm"><x-icon name="gift" /></span><div><strong id="total-rewards">{{ $initial['total_rewards'] }}</strong><small>Kullanılan ödül</small></div><x-icon name="arrow" class="icon mini-stat-arrow" /></a>
</section>

<section class="customer-section">
    <div class="section-heading"><h2>Son hareketler</h2><a href="{{ route('customer.history', request()->query('from') === 'profile' ? ['from' => 'profile-stamps'] : []) }}">Tümünü gör <x-icon name="arrow" /></a></div>
    <div class="surface history-list" id="customer-history">
        @forelse ($initial['transactions'] as $t)
            <div class="history-item">
                <span class="history-icon {{ $t['type'] }}"><x-icon :name="$t['type'] === 'reward' ? 'gift' : 'coffee'" /></span>
                <div class="history-copy"><strong>{{ $t['description'] }}</strong><small>{{ $t['branch'] }} · {{ $t['date'] }}</small></div>
                <b class="amount {{ $t['amount'] > 0 ? 'positive' : '' }}">{{ $t['amount'] > 0 ? '+' : '' }}{{ $t['amount'] }}</b>
            </div>
        @empty
            <div class="empty compact"><x-icon name="coffee" /><strong>İlk damgan seni bekliyor</strong><p>Kasadaki QR kodu okutarak kartını doldurmaya başla.</p></div>
        @endforelse
    </div>
</section>

<section class="customer-section">
    <div class="section-heading"><h2>Nasıl çalışır?</h2></div>
    <div class="steps">
        <div><span>01</span><h3>QR kodu okut</h3><p>Alttaki yuvarlak butonla kasadaki kodu tara.</p></div>
        <div><span>02</span><h3>Onayı bekle</h3><p>Kasiyer isteğini onaylasın, damgan eklensin.</p></div>
        <div><span>03</span><h3>Ödülünü al</h3><p>Kartını tamamla ve ikramının keyfini çıkar.</p></div>
    </div>
</section>

<section class="customer-section">
    <div class="section-heading"><h2>Şubelerimiz</h2><span class="muted small">Her şubenin damga kartı ayrıdır</span></div>
    <div class="customer-branches">
        @foreach ($branches as $b)
            <button type="button" class="surface customer-branch" data-branch-dialog="branch-dialog-{{ $b->id }}" aria-haspopup="dialog" aria-controls="branch-dialog-{{ $b->id }}">
                <span class="customer-branch-visual">
                    <img src="{{ asset('assets/brand/mackbear-round.png') }}?v=3" alt="">
                </span>
                <span class="customer-branch-copy">
                    <strong>{{ $b->name }}</strong>
                    @if ($b->address)
                        <small><x-icon name="pin" /><span>{{ $b->address }}</span></small>
                    @endif
                </span>
                <span class="customer-branch-more">Şubeyi görüntüle <x-icon name="arrow" class="icon customer-branch-arrow" /></span>
            </button>
        @endforeach
    </div>
</section>

@foreach ($branches as $b)
<dialog id="branch-dialog-{{ $b->id }}" class="modal branch-dialog" aria-labelledby="branch-dialog-title-{{ $b->id }}">
    <div class="modal-body">
        <button type="button" class="icon-button modal-close" data-close aria-label="Kapat"><x-icon name="close" /></button>
        <div class="branch-dialog-header">
            <img src="{{ asset('assets/brand/mackbear-round.png') }}?v=3" alt="">
            <span class="eyebrow">MACKBEAR ŞUBESİ</span>
            <h2 id="branch-dialog-title-{{ $b->id }}">Mackbear {{ $b->name }}</h2>
        </div>
        <div class="branch-details">
            @if ($b->address)
                <a class="branch-detail" href="https://www.google.com/maps/search/?api=1&amp;query={{ urlencode('Mackbear Coffee '.$b->address) }}" target="_blank" rel="noopener noreferrer">
                    <span class="context-icon"><x-icon name="pin" /></span>
                    <span class="branch-detail-copy"><small>Adres</small><strong>{{ $b->address }}</strong></span>
                    <x-icon name="arrow" class="icon branch-detail-arrow" />
                </a>
            @endif
            @if ($b->phone)
                <a class="branch-detail" href="tel:{{ preg_replace('/[^0-9+]/', '', $b->phone) }}">
                    <span class="context-icon"><x-icon name="call" /></span>
                    <span class="branch-detail-copy"><small>Telefon</small><strong>{{ $b->phone }}</strong></span>
                    <x-icon name="arrow" class="icon branch-detail-arrow" />
                </a>
            @endif
            @if ($b->instagram)
                <a class="branch-detail" href="https://www.instagram.com/{{ rawurlencode($b->instagram) }}/" target="_blank" rel="noopener noreferrer">
                    <span class="context-icon"><x-icon name="instagram" /></span>
                    <span class="branch-detail-copy"><small>Instagram</small><strong>{{ '@'.$b->instagram }}</strong></span>
                    <x-icon name="arrow" class="icon branch-detail-arrow" />
                </a>
            @endif
            @if ($b->working_hours)
                <div class="branch-detail">
                    <span class="context-icon"><x-icon name="clock" /></span>
                    <span class="branch-detail-copy"><small>Çalışma saatleri</small><strong>{{ $b->working_hours }}</strong></span>
                </div>
            @endif
            @if ($b->website && in_array(strtolower((string) parse_url($b->website, PHP_URL_SCHEME)), ['http', 'https'], true))
                <a class="branch-detail" href="{{ $b->website }}" target="_blank" rel="noopener noreferrer">
                    <span class="context-icon"><x-icon name="globe" /></span>
                    <span class="branch-detail-copy"><small>Web sitesi</small><strong>{{ parse_url($b->website, PHP_URL_HOST) ?: $b->website }}</strong></span>
                    <x-icon name="arrow" class="icon branch-detail-arrow" />
                </a>
            @endif
            @if (! $b->address && ! $b->phone && ! $b->instagram && ! $b->working_hours && ! $b->website)
                <p class="muted text-center">Bu şubenin iletişim bilgileri henüz eklenmedi.</p>
            @endif
        </div>
        @if ($b->address)
            <a class="btn primary full branch-directions" href="https://www.google.com/maps/dir/?api=1&amp;destination={{ urlencode('Mackbear Coffee '.$b->address) }}" target="_blank" rel="noopener noreferrer"><x-icon name="pin" /> Yol tarifi al</a>
        @endif
    </div>
</dialog>
@endforeach
@endsection
