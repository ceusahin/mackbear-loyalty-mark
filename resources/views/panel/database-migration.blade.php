@extends('layouts.panel')
@section('title', 'Database Migration')
@section('panel')
<div class="page-heading">
    <div>
        <span class="eyebrow">SİSTEM YÖNETİMİ</span>
        <h1>Database Migration</h1>
        <p class="muted">Veritabanı tablolarını oluşturun ve uygulamanın yeni sürümleri için güncelleyin.</p>
    </div>
</div>

<section class="surface panel-card">
    <h2>{{ $pendingCount > 0 ? $pendingCount.' migration çalıştırılmayı bekliyor' : 'Veritabanı güncel' }}</h2>
    <p class="muted mt">Yalnızca daha önce çalıştırılmamış migration dosyaları sırayla çalıştırılır. Mevcut kayıtlar korunur.</p>
    <form method="POST" action="{{ route('panel.database-migration.run') }}" class="mt">
        @csrf
        <button class="btn primary" type="submit" @disabled($pendingCount === 0 && ! request()->attributes->get('initial_database_setup'))>
            <x-icon name="download" /> Migration'ları çalıştır
        </button>
    </form>
</section>

<section class="surface panel-card flush mt">
    <div class="section-heading padded"><h2>Migration dosyaları</h2></div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr><th>Dosya</th><th>Durum</th><th>Grup</th></tr>
            </thead>
            <tbody>
                @foreach($migrations as $migration)
                    <tr>
                        <td style="overflow-wrap:anywhere"><code>{{ $migration['name'] }}</code></td>
                        <td><span class="badge">{{ $migration['ran'] ? 'Çalıştırıldı' : 'Bekliyor' }}</span></td>
                        <td>{{ $migration['batch'] ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
@endsection
