@extends('roadai.layouts.entry')
@section('title','Вход администратора')
@section('intro','Используйте почту и пароль аккаунта с правами администратора.')
@section('fields')
<form class="entryForm" action="{{ route('staff.auth') }}" method="post">@csrf
<label>Электронная почта<input type="email" name="email" value="{{ is_string(old('email'))?old('email'):'' }}" required maxlength="200" autocomplete="username"></label>
<label>Пароль<input name="password" type="password" required autocomplete="current-password"></label>
<button type="submit">Войти в управление</button></form>
@endsection
@section('switch')<a href="{{ route('ra.login') }}">Вход для путешественников</a>@endsection
