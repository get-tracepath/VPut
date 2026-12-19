@extends('roadai.layouts.app')
@section('title','Управление')
@section('content')
<div class="staff stack">
<div class="row spread flow"><h1>Управление VPut</h1><form action="{{ route('staff.logout') }}" method="post">@csrf<button class="soft">Выйти</button></form></div>

<div class="stats">@foreach($stats as $label=>$n)<div @class(['card','urgent'=>$label==='Открытые SOS' && $n])><small>{{ $label }}</small><h2>{{ $n }}</h2></div>@endforeach</div>
<div class="charts"><section class="card stack"><div class="row spread flow"><h2>Регистрации</h2><small>За последние 30 дней</small></div>
<div class="bars">@foreach($series as $day=>$n)<div tabindex="0" aria-label="{{ $day }} · {{ $n }}"><span style="height:{{ max(3,round(100*$n/max(1,$series->max()))) }}%"></span><b>{{ substr($day,8) }}.{{ substr($day,5,2) }} · {{ $n }}</b></div>@endforeach</div>
<div class="row spread"><small>{{ $series->keys()->first() }}</small><small>Сегодня · {{ $series->last() }}</small></div></section>
<section class="card stack"><h2>Статус заявок</h2>
@foreach(['pending'=>'На рассмотрении','accepted'=>'Приняты','declined'=>'Отклонены'] as $state=>$label)
<div><div class="row spread"><span>{{ $label }}</span><strong>{{ $requests[$state]??0 }}</strong></div>
<progress aria-label="{{ $label }}" value="{{ $requests[$state]??0 }}" max="{{ max(1,$requests->sum()) }}"></progress></div>
@endforeach</section></div>
<nav class="row flow">@foreach(['signals'=>'SOS','members'=>'Люди','journeys'=>'Поездки','checks'=>'Жалобы и права','reviews'=>'Отзывы'] as $id=>$text)<a class="btn soft" href="#{{ $id }}">{{ $text }}</a>@endforeach</nav>
<section class="card stack" id="signals"><h2>Сигналы SOS</h2>
<div class="tableWrap"><table><thead><tr><th>Отправитель</th><th>Время сервера</th><th>Поездка</th><th>Статус</th></tr></thead><tbody>
@forelse($alerts as $alert)
<tr><td>{{ $alert->name }}</td><td>{{ $alert->created_at }}</td><td>{{ $alert->trip_id?'№ '.$alert->trip_id:'Удалена' }}</td><td>
@if($alert->resolved_at)Обработан {{ $alert->resolved_at }} @else<form method="post" action="{{ route('staff.resolve',$alert->id) }}">@csrf<button>Отметить обработанным</button></form>@endif</td></tr>
@empty<tr><td colspan="4">Сигналов нет</td></tr>@endforelse
</tbody></table></div>@include('roadai.parts.pages',['list'=>$alerts->fragment('signals')])</section>
<section class="card stack" id="members"><h2>Пользователи</h2>
<form class="row" action="{{ route('staff.home') }}#members"><input name="q" type="search" aria-label="Поиск пользователей" placeholder="Имя или почта" maxlength="100" value="{{ $q }}"><button>Найти</button></form>
<div class="tableWrap"><table><thead><tr><th>Пользователь</th><th>Роль</th><th>Доступ</th><th>Права</th></tr></thead><tbody>
@forelse($users as $user)
<tr><td><strong>{{ $user->name }}</strong><br>{{ $user->email }}</td><td>{{ $user->role??'user' }}</td><td>
@if($user->role!=='admin')<form method="post" action="{{ route('staff.block',$user->user_id) }}" data-confirm="{{ $user->suspended_at?'Разблокировать пользователя?':'Заблокировать пользователя?' }}">@csrf<button class="soft" name="blocked" value="{{ $user->suspended_at?0:1 }}">{{ $user->suspended_at?'Разблокировать':'Заблокировать' }}</button></form>@endif</td><td>
@if($user->role && !$user->suspended_at && $user->user_id!=auth()->id())
<details><summary>Изменить роль</summary><form method="post" action="{{ route('ra.role',$user->user_id) }}">@csrf<input type="password" name="current_password" required placeholder="Пароль администратора" autocomplete="current-password"><button name="role" value="{{ $user->role==='admin'?'user':'admin' }}">{{ $user->role==='admin'?'Снять права':'Назначить администратором' }}</button></form></details>@endif
</td></tr>
@empty<tr><td colspan="4">Никого не нашли</td></tr>@endforelse</tbody></table></div>
@include('roadai.parts.pages',['list'=>$users->fragment('members')])</section>
<section class="card stack" id="journeys"><h2>Поездки</h2><div class="tableWrap"><table><thead><tr><th>Маршрут</th><th>Водитель</th><th>Дата</th><th>Действие</th></tr></thead><tbody>
@forelse($trips as $trip)
<tr><td><a href="{{ route('ra.show',$trip) }}">№ {{ $trip->id }} · {{ $trip->title() }}</a></td><td>{{ $trip->owner->name }}</td><td>{{ $trip->departure }}</td><td>
@if($trip->status==='open')<form method="post" action="{{ route('staff.hide',$trip) }}">@csrf<button class="soft">Снять с публикации</button></form>
@else<details><summary>Удалить поездку</summary><form method="post" action="{{ route('staff.destroy',$trip) }}" data-confirm="Удалить поездку и связанные данные навсегда?">@csrf @method('DELETE')
<p>Будут удалены заявки, переписка и отзывы поездки.</p><input type="password" name="current_password" required placeholder="Ваш пароль" autocomplete="current-password"><button class="danger">Удалить навсегда</button></form></details>@endif</td></tr>
@empty<tr><td colspan="4">Поездок пока нет</td></tr>@endforelse</tbody></table></div>
@include('roadai.parts.pages',['list'=>$trips->fragment('journeys')])</section>
<div id="checks">@include('roadai.parts.moderation')</div>
<section id="reviews" class="card stack"><h2>Отзывы</h2>
@forelse($reviews as $review)<form method="post" action="{{ route('ra.delete',$review) }}" class="row spread flow">@csrf @method('DELETE')
<a href="{{ route('ra.show',$review->trip_id) }}">№ {{ $review->trip_id }}</a><span>{{ $review->rating }} ★ · {{ $review->comment }}</span><button class="soft">Удалить</button></form>
@empty<p>Отзывов пока нет</p>@endforelse
@include('roadai.parts.pages',['list'=>$reviews->fragment('reviews')])</section></div>
@endsection
