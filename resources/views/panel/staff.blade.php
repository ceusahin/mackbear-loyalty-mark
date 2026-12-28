@extends('layouts.panel')
@section('title', 'Çalışanlar')
@section('panel')
<div class="page-heading"><div><span class="eyebrow">EKİP YÖNETİMİ</span><h1>Çalışanlar</h1><p class="muted">Kasiyerler yalnızca atandıkları şubenin isteklerini onaylayabilir.</p></div></div>

<details class="surface panel-card create-details" @if($errors->any() && old('_form') === 'new-staff') open @endif>
<summary class="btn primary"><x-icon name="plus" /> Yeni çalışan ekle</summary>
@include('partials.staff-form', ['member' => null])
</details>

<div class="staff-list">
@foreach($staffMembers as $member)
<section class="surface staff-card">
<details>
<summary>
<div class="table-user"><span class="avatar">{{ $member->initials() }}</span><div><strong>{{ $member->name }}</strong><small>{{ '@'.$member->username }}</small></div></div>
<div class="staff-meta"><span>{{ $member->isAdmin() ? 'Genel yönetici' : $member->branch?->name.' · Kasiyer' }}</span><span class="badge {{ $member->is_active ? '' : 'muted-badge' }}">{{ $member->is_active ? 'Aktif' : 'Pasif' }}</span><span class="text-button">Düzenle</span></div>
</summary>
@include('partials.staff-form', ['member' => $member])
</details>
</section>
@endforeach
</div>
@endsection
