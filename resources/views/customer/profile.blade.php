@extends('layouts.customer')
@section('title', 'Profil Ayarları')
@section('customer')
<section class="greeting"><div><span class="eyebrow">HESABIM</span><h1>Profil ayarları</h1></div></section>
<section class="profile-hero">
    <span class="avatar large">{{ auth()->user()->initials() }}</span>
    <div><h2>{{ auth()->user()->name }}</h2><p>{{ '@'.auth()->user()->username }}</p></div>
    <span class="badge">Mackbear Club</span>
</section>
@include('partials.profile-forms')
<button type="button" class="install-banner" data-install>
    <img src="{{ asset('assets/brand/icon-192.png') }}?v=2" alt="">
    <span><strong>Uygulamayı yükle</strong><small>Mackbear Club'ı ana ekranına ekle.</small></span>
    <x-icon name="download" />
</button>
<div class="profile-footer">
    <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn danger-outline full" type="submit"><x-icon name="logout" /> Çıkış yap</button></form>
    <a href="{{ route('privacy') }}">KVKK Aydınlatma Metni</a>
</div>
@endsection
