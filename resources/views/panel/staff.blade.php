@extends('layouts.panel')
@section('title', 'Çalışanlar')
@section('panel')
<div class="page-heading">
    <div>
        <span class="eyebrow">EKİP YÖNETİMİ</span>
        <h1>Çalışanlar</h1>
        <p class="muted">{{ auth()->user()->isMainAdmin() ? 'Şubelere yönetici ve kasiyer ekleyin, mevcut çalışanları yönetin.' : 'Bu şubenin kasiyer hesaplarını ekleyin ve yönetin.' }}</p>
    </div>
    <div class="heading-actions">
        @include('panel.partials.branch-filter', ['branches' => $branches, 'standalone' => true, 'action' => route('panel.staff')])
    </div>
</div>

<details class="surface panel-card create-details" @if($errors->any() && old('_form') === 'new-staff') open @endif>
<summary class="btn primary"><x-icon name="plus" /> {{ auth()->user()->isMainAdmin() ? 'Yeni çalışan ekle' : 'Yeni kasiyer ekle' }}</summary>
@include('partials.staff-form', ['member' => null])
</details>

<div class="staff-list">
@forelse($staffMembers as $member)
<section class="surface staff-card">
@if(auth()->user()->isMainAdmin() || $member->role === 'cashier')
<details>
<summary>
<div class="table-user"><span class="avatar">{{ $member->initials() }}</span><div><strong>{{ $member->name }}</strong><small>{{ '@'.$member->username }}</small></div></div>
<div class="staff-meta"><span>{{ $member->branch?->name }} · {{ $member->isAdmin() ? 'Yönetici' : 'Kasiyer' }}</span><span class="badge {{ $member->is_active ? '' : 'muted-badge' }}">{{ $member->is_active ? 'Aktif' : 'Pasif' }}</span><span class="text-button">Düzenle</span></div>
</summary>
@include('partials.staff-form', ['member' => $member])
</details>
@else
<div class="staff-readonly">
<div class="table-user"><span class="avatar">{{ $member->initials() }}</span><div><strong>{{ $member->name }}</strong><small>{{ '@'.$member->username }}</small></div></div>
<div class="staff-meta"><span>{{ $member->branch?->name }} · Yönetici</span><span class="badge {{ $member->is_active ? '' : 'muted-badge' }}">{{ $member->is_active ? 'Aktif' : 'Pasif' }}</span></div>
</div>
@endif
</section>
@empty
<div class="surface panel-card"><p class="muted">Bu şubede henüz çalışan yok.</p></div>
@endforelse
</div>
@endsection
