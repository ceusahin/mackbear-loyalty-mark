@extends('layouts.base')
@section('body', 'customer-body')
@section('content')
<div class="customer-shell">
    <header class="customer-header">
        <a href="{{ route('customer.stamps') }}" aria-label="Mackbear ana sayfa"><img src="{{ asset('assets/brand/mackbear-wordmark.svg') }}?v=1" alt="Mackbear Coffee Co." width="426" height="85"></a>
    </header>
    <main class="customer-main">
        @include('partials.alerts')
        @yield('customer')
    </main>
    <nav class="dock" aria-label="Ana menü">
        <a href="{{ route('customer.stamps') }}" class="dock-item {{ request()->routeIs('customer.stamps', 'customer.history') ? 'active' : '' }}" @if(request()->routeIs('customer.stamps', 'customer.history')) aria-current="page" @endif>
            <x-icon name="card" /><span>Damgalarım</span>
        </a>
        <div class="dock-center">
            <button type="button" class="scan-button" data-scan="stamp" aria-label="QR kod okut"><x-icon name="qr" /></button>
            <span>QR Okut</span>
        </div>
        <a href="{{ route('customer.profile') }}" class="dock-item {{ request()->routeIs('customer.profile') ? 'active' : '' }}" @if(request()->routeIs('customer.profile')) aria-current="page" @endif>
            <x-icon name="user" /><span>Profil</span>
        </a>
    </nav>
</div>

<dialog id="scanner-dialog" class="modal scanner-modal">
    <div class="modal-body">
        <div class="modal-heading">
            <div><span class="eyebrow">MACKBEAR CLUB</span><h2 id="scanner-title">QR kod okut</h2></div>
            <button type="button" class="icon-button" id="scanner-close" aria-label="Kamerayı kapat"><x-icon name="close" /></button>
        </div>
        <p class="muted" id="scanner-description">Kameranı kasada bulunan Mackbear QR koduna doğrult.</p>
        <div class="camera-frame">
            <video id="camera" autoplay playsinline muted></video>
            <div class="scan-corners"><i></i><i></i><i></i><i></i><b></b></div>
            <div id="camera-placeholder" class="camera-placeholder"><x-icon name="qr" /><span>Kamera açılıyor…</span></div>
        </div>
        <p id="scanner-error" class="inline-error" role="alert" hidden></p>
        <label class="btn outline full upload-button">
            <x-icon name="image" /> QR kod görseli seç
            <input type="file" id="qr-file" accept="image/*" hidden>
        </label>
        <canvas id="qr-canvas" hidden></canvas>
    </div>
</dialog>

<dialog id="request-dialog" class="modal small-modal">
    <div class="modal-body text-center">
        <div id="request-symbol" class="status-symbol"><x-icon name="clock" /></div>
        <span class="eyebrow" id="request-branch"></span>
        <h2 id="request-title" aria-live="polite">Onay bekleniyor</h2>
        <p class="muted" id="request-description"></p>
        <div class="request-timer" id="request-timer"></div>
        <p id="request-error" class="inline-error" role="alert" hidden></p>
        <button type="button" class="btn outline full" id="request-cancel">İsteği iptal et</button>
        <button type="button" class="btn primary full" id="request-done" hidden>Tamam</button>
    </div>
</dialog>

<template id="tpl-clock"><x-icon name="clock" /></template>
<template id="tpl-check"><x-icon name="check" /></template>
<template id="tpl-close"><x-icon name="close" /></template>
<template id="tpl-coffee"><x-icon name="coffee" /></template>
<template id="tpl-gift"><x-icon name="gift" /></template>
<template id="tpl-stamp"><img class="stamp-logo" src="{{ asset('assets/brand/mackbear-round.png') }}?v=3" alt=""></template>
@endsection

@push('scripts')
<script id="customer-config">
window.CustomerConfig = {{ \Illuminate\Support\Js::from([
    'state' => route('customer.state'),
    'scan' => route('customer.scan'),
    'testRequest' => route('customer.test-request'),
    'cancel' => url('/api/customer/requests/__ID__/cancel'),
    'seen' => url('/api/customer/requests/__ID__/seen'),
    'initial' => $initial ?? null,
]) }};
</script>
<script src="{{ asset('assets/js/customer.js') }}?v=12" defer></script>
<script src="{{ asset('assets/js/profile.js') }}?v=2" defer></script>
@endpush

@push('head')
<link rel="stylesheet" href="{{ asset('assets/css/profile.css') }}?v=2">
@endpush
