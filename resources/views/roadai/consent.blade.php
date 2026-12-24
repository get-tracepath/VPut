@extends('roadai.layouts.entry')
@section('title','Обработка персональных данных')
@section('intro','VPut использует данные аккаунта для входа, планирования поездок, заявок и переписки. Доступ к местоположению можно разрешить отдельно.')
@section('fields')
<form method="post" class="entryForm" action="{{ route('ra.consent.save') }}">
    @csrf
    @include('roadai.parts.consent')
    <button type="submit">Продолжить</button>
</form>
@endsection
@section('switch')
<form method="post" action="{{ route('ra.logout') }}">@csrf<button class="soft">Выйти</button></form>
@endsection
