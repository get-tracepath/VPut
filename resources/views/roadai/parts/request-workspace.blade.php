<div class="row spread flow requestHeading"><h1>Заявки и чаты</h1>
<nav class="requestNav row flow" aria-label="Направление заявок">
@foreach(['in'=>'Входящие (я водитель)','out'=>'Исходящие (я пассажир)'] as $key=>$label)
<a href="{{ isset($chat)?route('ra.chat',[$chat->id,'side'=>$key]):route('ra.people',['side'=>$key]) }}" @if($side===$key) aria-current="page" @endif>{{ $label }}</a>
@endforeach
</nav></div>
<div class="requestsBoard">
@if($side==='in')
@forelse($mine as $trip)
<section class="card stack requestTrip">
<div class="row flow spread"><div>
<b class="chip">{{ $trip->departure }} {{ $trip->leave_time }}</b>
<b class="chip green">{{ $trip->status==='open'?'Мест свободно · '.($trip->seats-$trip->accepted()->count()):$trip->phaseLabel() }}</b>
<h2 class="rideTitle">{{ $trip->title() }}</h2><p>{{ $trip->vehicle }}</p></div>
<a href="{{ route('ra.show',$trip) }}">Открыть поездку →</a></div>
@if($trip->status==='private')
<details><summary>Опубликовать поездку</summary>@include('roadai.parts.publish')</details>
@else
@forelse($trip->members->whereIn('status',['pending','accepted']) as $member)
<div class="requestApplicant tile stack">
@include('roadai.parts.person',['traveller'=>$member->user])
<p>{{ $member->passenger_note }}</p>
@if(!in_array($member->user_id,$excluded))
<a class="chatLink" href="{{ route('ra.chat',$member->id) }}">Написать пассажиру</a>
@if($member->status==='accepted')<b class="chip green">{{ $trip->started_at?$trip->phaseLabel():'В экипаже' }}</b>
@else
<form class="row flow requestActions" method="post" action="{{ route('ra.decide',$trip) }}">@csrf
<input type="hidden" name="member" value="{{ $member->id }}">
<button name="status" value="accepted" @disabled($trip->accepted()->count()>=$trip->seats)>Принять</button>
<button class="soft" name="status" value="declined">Отклонить</button>
</form>
@endif
@endif
</div>
@empty<p>Поездка видна пассажирам. Здесь появятся заявки.</p>@endforelse
@endif
</section>
@empty
<section class="card"><h2>Как найти попутчиков?</h2><p>Сохраните маршрут и укажите количество свободных мест. После публикации поездку увидят пассажиры во вкладке «Водители».</p></section>
@endforelse
@include('roadai.parts.pages',['list'=>$mine])
@else
@forelse($outgoing as $entry)
@php($me=$entry)
@php($trip=$entry->trip)
<article class="card stack requestTrip"><div class="row spread flow"><h2>{{ $entry->trip->title() }}</h2>@include('roadai.parts.status')</div>
@include('roadai.parts.person',['traveller'=>$entry->trip->owner])
@if($entry->passenger_note)<p>{{ $entry->passenger_note }}</p>@endif
<div class="row flow"><a class="btn soft" href="{{ route('ra.chat',$entry->id) }}">Чат</a>
@if($entry->status==='accepted'||$entry->trip->status==='open')<a href="{{ route('ra.show',$entry->trip) }}">К поездке →</a>@endif
@if(in_array($entry->status,['pending','accepted'])&&in_array($entry->trip->status,['open','closed'])&&!$entry->trip->cancelled_at&&!$entry->trip->completed_at&&!$entry->trip->started_at&&$entry->trip->departure>=today()->toDateString())<form action="{{ route('ra.withdraw',$entry->trip) }}" method="post">@csrf<button class="soft">{{ $entry->status==='accepted'?'Отказаться от поездки':'Отозвать заявку' }}</button></form>@endif
</div></article>
@empty<section class="card"><h2>Исходящих заявок нет</h2><a href="{{ route('ra.drivers') }}">Найти поездку →</a></section>@endforelse
@include('roadai.parts.pages',['list'=>$outgoing])
@endif
</div>
