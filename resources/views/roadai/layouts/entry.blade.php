@extends('roadai.layouts.app')
@push('head')
<link rel="stylesheet" href="{{ asset('roadai-assets/css/entry.css') }}">
@endpush
@push('scripts')
<script type="module" src="{{ asset('roadai-assets/js/entry.js') }}"></script>
@endpush
@section('content')
<section class="entryShell">
    <aside class="entryArt" aria-label="Автопутешествия с VPut">
        <span><i></i> VPut · Автопутешествия</span>
        <div><strong>В дорогу вместе</strong><p>Планируйте маршруты, находите попутчиков и делите расходы на поездку.</p></div>
    </aside>
    <div class="entryPane">
        <div class="entryTitle">
            <span class="logo" aria-hidden="true"><svg width="26" height="26" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" fill="white"/><path d="M17 7l-3 7-7 3 3-7z" fill="#066b51"/><circle cx="12" cy="12" r="1" fill="white"/></svg></span>
            <h1>@yield('title')</h1>
            <p>@yield('intro')</p>
        </div>
        @yield('fields')
        <footer>@yield('switch')</footer>
    </div>
</section>
@endsection
