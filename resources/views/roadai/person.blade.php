@extends('roadai.layouts.app')
@section('title','Профиль путешественника')
@section('content')
<div class="duo">
<section class="card stack"><h1>Профиль</h1>
@include('roadai.parts.person',['traveller'=>$person])
<div class="tile stack"><small>На VPut с {{ $person->created_at?->format('m.Y') }}</small>
<strong>За рулём · завершено {{ $finished }} · отменено {{ $cancelled }}</strong>
@foreach($scores as $score)<span>{{ $score->driving?'Водитель':'Пассажир' }} · ★ {{ number_format($score->score,1,',',' ') }} · отзывов {{ $score->votes }}</span>@endforeach</div>
<small>Имя и сведения указывает пользователь. Проверки отмечены отдельно. Завершённые поездки подтверждены водителем.</small>
@if($person->id!==auth()->id())
<form method="post" action="{{ route('ra.saved.add') }}">@csrf<input type="hidden" name="kind" value="person"><button class="soft" name="target" value="{{ $person->id }}">☆ В избранное</button></form>
@if($invitations->isNotEmpty())
<details><summary>Пригласить в поездку</summary>
<p>Путешественник получит приглашение в VPut и сможет подать заявку. Место останется свободным до подтверждения.</p>
@foreach($invitations as $ride)
<form method="post" action="{{ route('ra.invite',$ride) }}">@csrf
<button class="soft" name="person" value="{{ $person->id }}">{{ $ride->title() }} · {{ $ride->departure }}</button></form>
@endforeach</details>@endif
<details id="safety"  open><summary>Пожаловаться или заблокировать</summary>
<form method="post" class="stack" action="{{ route('ra.safety',$person) }}">@csrf
<label>Причина жалобы<textarea name="reason" maxlength="700" required></textarea></label>
<button name="action" value="report">Отправить модератору</button>
<small>Блокировка скроет поездки и чаты друг от друга. Действующие бронирования сохраняются.</small>
<button class="soft" formnovalidate name="action" value="block">Заблокировать</button></form></details>
@endif
</section>
<section class="card stack" id="feedback"><h2>Отзывы · {{ $reviews->total() }}</h2>
@forelse($reviews as $review)<article class="tile"><strong>★ {{ $review->rating }} · {{ $review->created_at->format('d.m.Y') }}</strong>@if($review->tags)<div class="row flow">@foreach($review->tags as $tag)<span class="chip">{{ $tag }}</span>@endforeach</div>@endif @if($review->comment)<p>{{ $review->comment }}</p>@endif</article>@empty<p class="vacant">Здесь появятся отзывы после поездок.</p>@endforelse
@include('roadai.parts.pages',['list'=>$reviews])
</section></div>
@endsection

