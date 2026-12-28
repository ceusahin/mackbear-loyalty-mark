<div class="admin-insights">
    <div class="stats-grid admin-stats">
        <div class="stat-card featured"><div><span>Toplam müşteri</span><x-icon name="users" /></div><strong>{{ $insights['customers'] }}</strong><small>{{ $insights['active_customers'] }} aktif üye</small></div>
        <div class="stat-card"><div><span>Bu ay yeni üye</span><x-icon name="spark" /></div><strong>{{ $insights['new_month'] }}</strong><small>Bu hafta {{ $insights['new_week'] }} · bugün {{ $insights['new_today'] }}</small></div>
        <div class="stat-card"><div><span>Toplam damga</span><x-icon name="coffee" /></div><strong>{{ $insights['stamps_total'] }}</strong><small>Bugün {{ $stats['stamps'] }} damga onaylandı</small></div>
        <div class="stat-card"><div><span>Teslim edilen ödül</span><x-icon name="gift" /></div><strong>{{ $insights['rewards_total'] }}</strong><small>Bugün {{ $stats['rewards'] }} ikram</small></div>
    </div>

    <div class="stats-grid admin-stats">
        <div class="stat-card"><div><span>Ödüle hazır</span><x-icon name="gift" /></div><strong>{{ $insights['ready_for_reward'] }}</strong><small>{{ $insights['is_global'] ? 'Şubesinin damga hedefini tamamlayanlar' : $insights['stamp_goal'].' damgayı tamamlayanlar' }}</small></div>
        <div class="stat-card"><div><span>Ödüle yakın</span><x-icon name="card" /></div><strong>{{ $insights['near_reward'] }}</strong><small>Son 2 damgası kalan üyeler</small></div>
        <div class="stat-card"><div><span>Ortalama damga</span><x-icon name="chart" /></div><strong>{{ number_format($insights['avg_stamps'], 1, ',', '.') }}</strong><small>Üye başına mevcut bakiye</small></div>
        <div class="stat-card"><div><span>Bekleyen istek</span><x-icon name="bell" /></div><strong>{{ $insights['pending'] }}</strong><small>Kasa onayı bekleyen işlemler</small></div>
    </div>

    <div class="dashboard-grid">
        <section class="surface panel-card">
            <div class="section-heading"><div><h2>Son 14 gün damgalar</h2><p class="muted small">Onaylanan damga işlemleri, geri alınanlar hariç.</p></div></div>
            <div class="chart" role="img" aria-label="Son 14 gün damga grafiği">
                @foreach($insights['stamp_chart'] as $point)
                    <div class="chart-column">
                        <span class="chart-value">{{ $point['stamps'] }}</span>
                        <div class="chart-track"><div class="chart-bar" style="height: {{ $point['height'] }}%"></div></div>
                        <span class="chart-label">{{ $point['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </section>
        <section class="surface panel-card">
            <div class="section-heading"><div><h2>Şube performansı</h2><p class="muted small">Tüm zamanların damga, ödül ve müşteri sayıları.</p></div></div>
            <div class="branch-performance">
                @foreach($insights['branches'] as $branch)
                    <article class="performance-item">
                        <div class="performance-title">
                            <span class="context-icon"><x-icon name="store" /></span>
                            <div><strong>{{ $branch['name'] }}</strong><small>{{ $branch['active'] ? 'Aktif şube' : 'Pasif şube' }}</small></div>
                            <a class="icon-button" href="{{ route('panel.branches') }}" aria-label="{{ $branch['name'] }} QR kodları"><x-icon name="qr" /></a>
                        </div>
                        <div class="performance-numbers">
                            <div><strong>{{ $branch['stamps'] }}</strong><small>Damga</small></div>
                            <div><strong>{{ $branch['rewards'] }}</strong><small>Ödül</small></div>
                            <div><strong>{{ $branch['customers'] }}</strong><small>Müşteri</small></div>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    </div>

    <div class="dashboard-grid">
        <section class="surface panel-card">
            <div class="section-heading"><div><h2>Son 14 gün yeni müşteriler</h2><p class="muted small">{{ $insights['is_global'] ? 'Sadakat programına katılan yeni müşteriler.' : 'Bu şubeye ilk kez katılan müşteriler.' }}</p></div></div>
            <div class="chart" role="img" aria-label="Son 14 gün yeni üye grafiği">
                @foreach($insights['member_chart'] as $point)
                    <div class="chart-column">
                        <span class="chart-value">{{ $point['members'] }}</span>
                        <div class="chart-track"><div class="chart-bar members" style="height: {{ $point['height'] }}%"></div></div>
                        <span class="chart-label">{{ $point['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </section>
        <section class="surface panel-card">
            <div class="section-heading"><div><h2>Son müşteriler</h2><p class="muted small">{{ $insights['is_global'] ? 'En son kayıt olan müşteriler.' : 'Bu şubeye en son katılan müşteriler.' }}</p></div><a href="{{ route('panel.customers', auth()->user()->isMainAdmin() && request('branch') ? ['branch' => request('branch')] : []) }}">Tümünü gör <x-icon name="arrow" /></a></div>
            <div class="recent-members">
                @forelse($insights['recent_members'] as $member)
                    <div class="recent-member">
                        <div class="table-user"><span class="avatar small">{{ $member->initials() }}</span><div><strong>{{ $member->name }}</strong><small>{{ '@'.$member->username }} · {{ $member->created_at->format('d.m.Y') }}</small></div></div>
                        <span class="badge {{ $member->is_active ? '' : 'muted-badge' }}">{{ $member->stamps }} damga</span>
                    </div>
                @empty
                    <div class="empty compact"><x-icon name="users" /><strong>Henüz üye yok</strong></div>
                @endforelse
            </div>
        </section>
    </div>

    <section class="surface panel-card pending-card">
        <div class="section-heading"><div><h2>Onay bekleyen istekler</h2><p class="muted small">Müşteriler QR kodu okuttuğunda istekleri burada görünür.</p></div><span class="badge">Canlı</span></div>
        <div id="pending-list"><div class="empty compact"><x-icon name="qr" /><strong>Bekleyen istek yok</strong><p>Yeni müşteri istekleri otomatik olarak açılır.</p></div></div>
    </section>
</div>
