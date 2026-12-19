@extends('roadai.layouts.app')
@section('title','Профиль путешественника')
@section('content')
<div class="duo">
<section class="card stack"><h1>Профиль</h1>
@include('roadai.parts.person',['traveller'=>$person])
<small>Имя и сведения указывает пользователь. Проверки отмечены отдельно. Завершённые поездки подтверждены водителем.</small>
@if($person->id!==auth()->id())
<details id="safety" open><summary>Пожаловаться или заблокировать</summary>
<form method="post" class="stack" action="{{ route('ra.safety',$person) }}">@csrf
<label>Причина жалобы<textarea name="reason" maxlength="700" required></textarea></label>
<button name="action" value="report">Отправить модератору</button>
<small>Блокировка скроет поездки и чаты друг от друга. Действующие бронирования сохраняются.</small>
<button class="soft" formnovalidate name="action" value="block">Заблокировать</button></form></details>
@endif
</section>
<section class="card stack" id="feedback"><h2>Отзывы · {{ $reviews->total() }}</h2>
@forelse($reviews as $review)<article class="tile"><strong>★ {{ $review->rating }} · {{ $review->created_at->format('d.m.Y') }}</strong><p>{{ $review->comment }}</p></article>@empty<p class="vacant">Здесь появятся отзывы после поездок.</p>@endforelse
@include('roadai.parts.pages',['list'=>$reviews])
</section></div>
@endsection
