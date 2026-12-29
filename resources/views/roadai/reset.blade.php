@extends('roadai.layouts.app')
@section('title','Новый пароль')
@push('head')
<link rel="stylesheet" href="{{ asset('roadai-assets/css/identity.css') }}">
@endpush
@section('content')
<section class="card narrow stack identity">
<div><span class="chip">VPut · Личный кабинет</span><h1>Новый пароль</h1></div>
<p>Введите почту аккаунта и придумайте новый пароль.</p>
<form class="stack" method="post" action="{{ route('ra.update-password') }}" novalidate>
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <label>Почта
        <input type="email" name="email" autocomplete="email" required>
    </label>
    @error('email', 'reset')
        <span class="auth-error" role="alert">{{ $message }}</span>
    @enderror
    <label>Пароль от 10 символов
        <input type="password" name="password" autocomplete="new-password" required minlength="10">
    </label>
    @error('password', 'reset')
        <span class="auth-error" role="alert">{{ $message }}</span>
    @enderror
    <label>Повторите пароль
        <input type="password" name="password_confirmation" autocomplete="new-password" required minlength="10">
    </label>
    @error('password_confirmation', 'reset')
        <span class="auth-error" role="alert">{{ $message }}</span>
    @enderror
    <button>Сохранить пароль</button>
<small><a target="_blank" rel="noopener" href="/privacy">Как защищены ваши данные</a></small></form>
<a href="{{ route('ra.login') }}">← Вернуться ко входу</a>
</section>
@endsection
