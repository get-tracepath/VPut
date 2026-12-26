@extends('roadai.layouts.entry')
@section('title','Создать аккаунт')
@section('intro','Один профиль для поездок за рулём и в роли пассажира.')
@section('fields')
<form method="post" action="{{ route('ra.register') }}" class="entryForm">
    @csrf
    <div class="entryPair">
    @include('roadai.parts.entry-field', ['bag'=>'register','field'=>'name','title'=>'Имя'])
    @include('roadai.parts.entry-field', ['bag'=>'register','field'=>'surname','title'=>'Фамилия'])
    </div>
    @include('roadai.parts.entry-field', ['bag'=>'register','field'=>'email','title'=>'Почта'])
    <div class="entryPair">
        @include('roadai.parts.entry-field', ['bag'=>'register','field'=>'password','title'=>'Пароль'])
        @include('roadai.parts.entry-field', ['bag'=>'register','field'=>'password_confirmation','title'=>'Повторите пароль'])
    </div>
    @include('roadai.parts.otp')
    <small>Как мы используем ваши данные · <a href="{{ route('ra.privacy') }}" target="_blank" rel="noopener">Конфиденциальность</a></small>
    <button type="submit">Зарегистрироваться</button>
</form>
@endsection
@section('switch')
Уже есть аккаунт? <a href="{{ route('ra.login') }}">Войти</a>
@endsection
