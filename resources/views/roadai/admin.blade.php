@extends('roadai.layouts.app')
@section('title','Управление')
@section('content')
@include('roadai.parts.moderation')
<section class="card stack"><h1>Управление RoadAI</h1><p>Поездок · {{ $count }} / Профилей · {{ $users->total() }}</p>
@foreach($users as $user)
<form class="row spread flow" method="post" action="{{ route('ra.role',$user->user_id) }}">@csrf
<div><strong>{{ $user->name }}</strong><p>{{ $user->email }} · {{ $user->role }}</p></div>
@if($user->user_id!=auth()->id())<input type="password" class="confirmPass" name="current_password" placeholder="Ваш пароль" aria-label="Подтвердите пароль администратора" required autocomplete="current-password"><button class="soft" name="role" value="{{ $user->role==='admin'?'user':'admin' }}">{{ $user->role==='admin'?'Снять права':'Назначить администратором' }}</button>@endif
</form>@endforeach
@include('roadai.parts.pages',['list'=>$users])
</section>
<section class="card stack"><h2>Модерация отзывов</h2>
@foreach($reviews as $review)
<form method="post" action="{{ route('ra.delete',$review) }}" class="row spread flow">@csrf @method('DELETE')
<a href="{{ route('ra.show',$review->trip_id) }}">№ {{ $review->trip_id }}</a>
<span>{{ $review->rating }} ★ · {{ $review->comment }}</span><button class="soft">Удалить</button></form>
@endforeach
@include('roadai.parts.pages',['list'=>$reviews])
</section>
@endsection
