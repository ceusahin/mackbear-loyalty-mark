@extends('layouts.auth')
@section('title', 'Geçersiz QR Kod')
@section('auth')
    <div class="status-symbol danger"><x-icon name="qr" /></div>
    <h2 class="auth-title">QR kod kullanılamıyor.</h2>
    <p class="auth-subtitle">Bu QR kod geçersiz veya ilgili şube şu anda aktif değil. Kasadaki güncel kodu okutabilirsin.</p>
    <a class="btn primary full" href="{{ route('home') }}">Mackbear'e git</a>
@endsection
