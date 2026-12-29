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
    <small>Если вы несовершеннолетний, обсудите регистрацию с законным представителем и получите его согласие, когда это требуется. <a href="/privacy" target="_blank" rel="noopener">Политика конфиденциальности</a></small>
    <label class="consentLine"><input type="checkbox" name="personal_data" value="1" required>
    <span>Даю <a href="/consent" target="_blank" rel="noopener">согласие на обработку персональных данных</a>, включая отправку кода по SMS.</span></label>
    @error('personal_data','register')<span class="auth-error" role="alert">{{ $message }}</span>@enderror
    @include('roadai.parts.otp')
    <label class="consentLine"><input type="checkbox" name="terms" value="1" required>
    <span>Принимаю <a href="/terms" target="_blank" rel="noopener">пользовательское соглашение</a>.</span></label>
    @error('terms','register')<span class="auth-error" role="alert">{{ $message }}</span>@enderror
    <button type="submit">Зарегистрироваться</button>
</form>
@endsection
@section('switch')
Уже есть аккаунт? <a href="{{ route('ra.login') }}">Войти</a>
@endsection
