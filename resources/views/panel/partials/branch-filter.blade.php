@if(auth()->user()->isMainAdmin())
    @if($standalone ?? false)
        <form method="GET" action="{{ $action }}">
            <select name="branch" aria-label="Şube filtresi" data-autosubmit>
                <option value="">Tüm şubeler</option>
                @foreach($branches as $filterBranch)<option value="{{ $filterBranch->id }}" @selected((string) request('branch') === (string) $filterBranch->id)>{{ $filterBranch->name }}</option>@endforeach
            </select>
            <noscript><button class="btn outline" type="submit">Filtrele</button></noscript>
        </form>
    @else
        <label class="field"><span>Şube</span><select name="branch"><option value="">Tüm şubeler</option>@foreach($branches as $filterBranch)<option value="{{ $filterBranch->id }}" @selected((string) request('branch') === (string) $filterBranch->id)>{{ $filterBranch->name }}</option>@endforeach</select></label>
    @endif
@endif
