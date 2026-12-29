@extends('roadai.layouts.entry')
@section('title','С возвращением')
@section('intro','Войдите, чтобы продолжить планирование поездки.')
@section('fields')
<form method="post" action="{{ route('ra.authenticate') }}" class="entryForm">
    @csrf
    @include('roadai.parts.entry-field', ['bag'=>'login','field'=>'email','title'=>'Почта'])
    @include('roadai.parts.entry-field', ['bag'=>'login','field'=>'password','title'=>'Пароль'])
    <a class="entryForgot" href="{{ route('ra.forgot') }}">Забыли пароль?</a>
    <button type="submit">Войти</button>
<small><a target="_blank" rel="noopener" href="/privacy">Как защищены ваши данные</a></small></form>
@endsection
@section('switch')
Нет аккаунта? <a href="{{ route('ra.signup') }}">Зарегистрироваться</a>
@endsection
