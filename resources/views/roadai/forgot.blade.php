@extends('roadai.layouts.app')
@section('title','Восстановить пароль')
@push('head')
<link rel="stylesheet" href="{{ asset('roadai-assets/css/identity.css') }}">
@endpush
@section('content')
<section class="card narrow stack identity">
<div><span class="chip">VPut · Личный кабинет</span><h1>Восстановить пароль</h1></div>
<p>Укажите адрес, который использовали при регистрации. На него придёт одноразовая ссылка.</p>
<form class="stack" method="post" action="{{ route('ra.send') }}" novalidate>
    @csrf
    <label>Почта
        <input type="email" name="email" autocomplete="email" required>
    </label>
    @error('email', 'forgot')
        <span class="auth-error" role="alert">{{ $message }}</span>
    @enderror
    <button>Отправить ссылку</button>
<small><a target="_blank" rel="noopener" href="/privacy">Как защищены ваши данные</a></small></form>
<a href="{{ route('ra.login') }}">← Вернуться ко входу</a>
</section>
@endsection
