@extends('roadai.layouts.app')
@push('head')
<link rel="stylesheet" href="{{ asset('roadai-assets/css/entry.css') }}">
@endpush
@push('scripts')
<script type="module" src="{{ asset('roadai-assets/js/entry.js') }}"></script>
@endpush
@section('content')
<section class="entryShell">
    <aside aria-hidden="true" class="entryArt">
        <span><i></i> RoadAI &nbsp; / &nbsp; Урал</span>
        <strong>Тюмень → Екатеринбург</strong>
    </aside>
    <div class="entryPane">
        <h1>@yield('title')</h1>
        <p>@yield('intro')</p>
        @yield('fields')
        <footer>@yield('switch')</footer>
    </div>
</section>
@endsection
