@extends('layouts.panel')
@section('title', 'İşlem Geçmişi')
@section('panel')
<div class="page-heading"><div><span class="eyebrow">KAYITLAR</span><h1>İşlem geçmişi</h1><p class="muted">Damga, ödül ve düzeltme işlemlerinin tamamı.</p></div>
<a class="btn outline" href="{{ route('panel.export', request()->query()) }}"><x-icon name="download" /> CSV indir</a></div>
<section class="surface panel-card flush">
<form class="filters" method="GET">
    <label class="field grow"><span>Müşteri</span><input name="q" value="{{ request('q') }}" placeholder="Ad veya kullanıcı adı"></label>
    @if(auth()->user()->isAdmin())
    <label class="field"><span>Şube</span><select name="branch"><option value="">Tüm şubeler</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected(request('branch') == $b->id)>{{ $b->name }}</option>@endforeach</select></label>
    @endif
    <label class="field"><span>İşlem türü</span><select name="type"><option value="">Tümü</option><option value="stamp" @selected(request('type') === 'stamp')>Damga</option><option value="reward" @selected(request('type') === 'reward')>Ödül</option><option value="reversal" @selected(request('type') === 'reversal')>Düzeltme</option></select></label>
    <label class="field"><span>Başlangıç</span><input type="date" name="from" value="{{ request('from') }}"></label>
    <label class="field"><span>Bitiş</span><input type="date" name="to" value="{{ request('to') }}"></label>
    <button class="btn primary" type="submit"><x-icon name="search" /> Filtrele</button>
    <a class="btn outline" href="{{ route('panel.transactions') }}">Temizle</a>
</form>
@include('partials.transactions-table')
@include('partials.pagination', ['paginator' => $transactions])
</section>
@endsection
