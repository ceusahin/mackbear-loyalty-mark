@extends('layouts.customer')
@php
    $historyTitle = match ($type) {
        'stamp' => 'Toplam damga',
        'reward' => 'Kullanılan ödüller',
        default => 'İşlem geçmişi',
    };
@endphp
@section('title', $historyTitle)
@section('customer')
@if (request()->query('from') === 'profile')
    <a class="back-link" href="{{ route('customer.profile') }}"><x-icon name="back" /> Profil</a>
@else
    <a class="back-link" href="{{ route('customer.stamps', request()->query('from') === 'profile-stamps' ? ['from' => 'profile'] : []) }}"><x-icon name="back" /> Damgalarım</a>
@endif
<section class="greeting"><div><span class="eyebrow">MACKBEAR CLUB</span><h1>{{ $historyTitle }}</h1>
@if ($type)
    <p class="muted">{{ $branch?->name }} şubesi · {{ $type === 'stamp' ? $transactions->sum('amount').' damga' : $transactions->count().' ödül' }}</p>
@else
    <p class="muted">Tüm şubelerdeki damga ve ödül hareketlerin.</p>
@endif
</div></section>
<div class="surface history-list">
@forelse ($transactions as $t)
    <div class="history-item">
        <span class="history-icon {{ $t->type }}"><x-icon :name="$t->type === 'reward' ? 'gift' : 'coffee'" /></span>
        <div class="history-copy">
            <strong>{{ $t->description }}</strong>
            @if ($type)
                <small>Şube: {{ $t->branch?->name ?? 'Mackbear' }}</small>
                <small>Tarih: <time datetime="{{ $t->created_at->toIso8601String() }}">{{ $t->created_at->format('d.m.Y H:i') }}</time></small>
                <small>İşlem sonrası bakiye: {{ $t->balance_after }} damga</small>
            @else
                <small>{{ $t->branch?->name }} · {{ $t->created_at->format('d.m.Y H:i') }}</small>
            @endif
        </div>
        <b class="amount {{ $t->amount > 0 ? 'positive' : '' }}">{{ $t->amount > 0 ? '+' : '' }}{{ $t->amount }}</b>
    </div>
@empty
    <div class="empty">
        @if ($type === 'reward')
            <x-icon name="gift" /><strong>Henüz ödül kullanmadın</strong><p>Kullandığın ödüller burada görünecek.</p>
        @else
            <x-icon name="coffee" /><strong>Henüz hareket yok</strong><p>İlk damganı aldığında burada görünecek.</p>
        @endif
    </div>
@endforelse
</div>
@endsection