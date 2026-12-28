@extends('layouts.customer')
@section('title', 'İşlem Geçmişi')
@section('customer')
<a class="back-link" href="{{ route('customer.stamps') }}"><x-icon name="back" /> Damgalarım</a>
<section class="greeting"><div><span class="eyebrow">MACKBEAR CLUB</span><h1>İşlem geçmişi</h1><p class="muted">Tüm şubelerdeki damga ve ödül hareketlerin.</p></div></section>
<div class="surface history-list">
@forelse ($transactions as $t)
    <div class="history-item">
        <span class="history-icon {{ $t->type }}"><x-icon :name="$t->type === 'reward' ? 'gift' : 'coffee'" /></span>
        <div class="history-copy"><strong>{{ $t->description }}</strong><small>{{ $t->branch?->name }} · {{ $t->created_at->format('d.m.Y H:i') }}</small></div>
        <b class="amount {{ $t->amount > 0 ? 'positive' : '' }}">{{ $t->amount > 0 ? '+' : '' }}{{ $t->amount }}</b>
    </div>
@empty
    <div class="empty"><x-icon name="coffee" /><strong>Henüz hareket yok</strong><p>İlk damganı aldığında burada görünecek.</p></div>
@endforelse
</div>
@include('partials.pagination', ['paginator' => $transactions])
@endsection
