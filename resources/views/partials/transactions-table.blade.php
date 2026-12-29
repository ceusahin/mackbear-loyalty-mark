<div class="table-wrap">
<table>
    <thead><tr><th>Müşteri</th><th>Şube</th><th>İşlem</th><th>Damga</th><th>Çalışan</th><th>Tarih</th>@if(auth()->user()->isAdmin())<th></th>@endif</tr></thead>
    <tbody>
    @forelse ($transactions as $t)
        <tr>
            <td><div class="table-user"><span class="avatar small">{{ $t->customer->initials() }}</span><div><strong>{{ $t->customer->name }}</strong><small>{{ '@'.$t->customer->username }}</small></div></div></td>
            <td>{{ $t->branch?->name ?? '—' }}</td>
            <td>{{ $t->description }} @if($t->reversal)<span class="badge muted-badge">Geri alındı</span>@endif</td>
            <td><b class="amount {{ $t->amount > 0 ? 'positive' : '' }}">{{ $t->amount > 0 ? '+' : '' }}{{ $t->amount }}</b></td>
            <td>{{ $t->actor->name }}</td>
            <td class="nowrap">{{ $t->created_at->format('d.m.Y H:i') }}</td>
            @if(auth()->user()->isAdmin())
            <td>
                @if($t->type !== 'reversal' && $t->type !== 'starting' && ! $t->reversal)
                <details class="row-details">
                    <summary class="text-button">Geri al</summary>
                    <form method="POST" action="{{ route('panel.reverse', $t->id) }}" class="inline-form">
                        @csrf
                        <input name="reason" placeholder="Düzeltme nedeni" aria-label="Düzeltme nedeni" minlength="3" maxlength="200" required>
                        <button class="btn danger-outline small" type="submit">Onayla</button>
                    </form>
                </details>
                @endif
            </td>
            @endif
        </tr>
    @empty
        <tr><td colspan="7"><div class="empty compact"><x-icon name="list" /><strong>Henüz işlem yok</strong><p>Onaylanan damga ve ödül işlemleri burada listelenir.</p></div></td></tr>
    @endforelse
    </tbody>
</table>
</div>
