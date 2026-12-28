@if (session('success'))
    <div class="alert success" role="status"><x-icon name="check" /><span>{{ session('success') }}</span></div>
@endif
@if ($errors->any())
    <div class="alert error" role="alert">
        <div>@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    </div>
@endif
