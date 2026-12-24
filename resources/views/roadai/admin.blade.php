@extends('roadai.layouts.app')
@section('title','Управление')
@section('content')
<div class="staff stack">
<div class="staffShell"><nav class="staffNav card stack" aria-label="Разделы управления">
<div class="staffIdentity"><strong>VPUT ADMIN</strong><small>Панель администратора</small></div>
@foreach(['overview'=>'Обзор','members'=>'Пользователи','journeys'=>'Поездки и модерация','arrival-disputes'=>'Споры по поездкам','bookings'=>'Заявки','signals'=>'SOS','checks'=>'Жалобы и права','reviews'=>'Отзывы'] as $id=>$text)
<a href="#{{ $id }}">{{ $text }}@if($id==='signals' && $stats['Открытые SOS'])<b class="chip alertCount">{{ $stats['Открытые SOS'] }}</b>@endif @if($id==='checks' && $stats['Открытые жалобы'])<b class="chip alertCount">{{ $stats['Открытые жалобы'] }}</b>@endif</a>
@endforeach
<form action="{{ route('staff.logout') }}" method="post">@csrf<button class="link staffLogout">↪ Выйти</button></form></nav>
<div class="staffContent stack"><div class="stack" id="overview">
<div class="stats staffPrimaryStats">
@foreach(['Всего пользователей'=>$stats['Пользователи'],'Активные поездки'=>$stats['Активные поездки'],'Заявки за месяц'=>$stats['Заявки · 30 дней'],'SOS / Жалобы'=>$stats['Открытые SOS']+$stats['Открытые жалобы']] as $label=>$n)
<div @class(['card','urgent'=>$label==='SOS / Жалобы' && $n])><small>{{ $label }}</small><h2>{{ $n }}</h2></div>
@endforeach</div>
<section class="card stack weeklyChart"><div class="row spread flow"><h2>Регистрации и поездки за 7 дней</h2><small>Данные на {{ now()->format('d.m H:i') }}</small></div>
<div class="row flow weekLegend"><small>● Регистрации</small><small>● Созданные поездки (кроме черновиков)</small></div>
@php($weekMax=max(1,$series->slice(-7)->max(),$tripSeries->max()??0))
<div class="weekBars">@foreach($series->slice(-7) as $day=>$n)
<div><strong>{{ $n }} / {{ $tripSeries[$day]??0 }}</strong><div><span title="Регистрации: {{ $n }}" style="height:{{ $n ? max(3,round(100*$n/$weekMax)) : 0 }}%"></span><span class="tripBar" title="Поездки: {{ $tripSeries[$day]??0 }}" style="height:{{ ($tripSeries[$day]??0) ? max(3,round(100*$tripSeries[$day]/$weekMax)) : 0 }}%"></span></div><small>{{ substr($day,8) }}.{{ substr($day,5,2) }}</small></div>
@endforeach</div></section>
<details class="card staffDetails"><summary>Подробная статистика</summary><div class="stats">@foreach($stats as $label=>$n)<div class="tile"><small>{{ $label }}</small><h2>{{ $n }}</h2></div>@endforeach</div>
<div class="charts"><section class="card stack"><div class="row spread flow"><h2>Регистрации</h2><small>За последние 30 дней</small></div>
<div class="bars">@foreach($series as $day=>$n)<div tabindex="0" aria-label="{{ $day }} · {{ $n }}"><span style="height:{{ max(3,round(100*$n/max(1,$series->max()))) }}%"></span><b>{{ substr($day,8) }}.{{ substr($day,5,2) }} · {{ $n }}</b></div>@endforeach</div>
<div class="row spread"><small>{{ $series->keys()->first() }}</small><small>Сегодня · {{ $series->last() }}</small></div></section>
<section class="card stack"><h2>Статус заявок</h2>
@foreach(['pending'=>'На рассмотрении','accepted'=>'Приняты','declined'=>'Отклонены'] as $state=>$label)
<div><div class="row spread"><span>{{ $label }}</span><strong>{{ $requests[$state]??0 }}</strong></div>
<progress aria-label="{{ $label }}" value="{{ $requests[$state]??0 }}" max="{{ max(1,$requests->sum()) }}"></progress></div>
@endforeach</section></div></details>
</div>
<section class="card stack" id="signals"><h2>Сигналы SOS</h2>
<form class="row flow" action="{{ route('staff.home') }}#signals"><label>Статус<select name="sos_state"><option value="">Все сигналы</option>@foreach(['open'=>'Открытые','resolved'=>'Обработанные'] as $key=>$name)<option value="{{ $key }}" @selected(($filters['sos_state']??'')===$key)>{{ $name }}</option>@endforeach</select></label><button>Показать</button></form>
<div class="tableWrap"><table><thead><tr><th>Отправитель</th><th>Время сервера</th><th>Поездка</th><th>Статус</th></tr></thead><tbody>
@forelse($alerts as $alert)
<tr><td>{{ $alert->name }}</td><td>{{ $alert->created_at }}</td><td>{{ $alert->trip_id?'№ '.$alert->trip_id:'Удалена' }}</td><td>
@if($alert->resolved_at)Обработан {{ $alert->resolved_at }} @else<form method="post" action="{{ route('staff.resolve',$alert->id) }}">@csrf<button>Отметить обработанным</button></form>@endif</td></tr>
@empty<tr><td colspan="4">Сигналов нет</td></tr>@endforelse
</tbody></table></div>@include('roadai.parts.pages',['list'=>$alerts->fragment('signals')])</section>
<section class="card stack" id="members"><h2>Пользователи</h2>
<form class="row" action="{{ route('staff.home') }}#members"><input name="q" type="search" aria-label="Поиск пользователей" placeholder="Имя или почта" maxlength="100" value="{{ $q }}"><label>Доступ<select name="role_filter"><option value="">Все</option>@foreach(['user'=>'Пользователи','admin'=>'Администраторы','blocked'=>'Заблокированные'] as $key=>$name)<option value="{{ $key }}" @selected(($filters['role_filter']??'')===$key)>{{ $name }}</option>@endforeach</select></label><button>Найти</button></form>
<div class="tableWrap"><table><thead><tr><th>Пользователь</th><th>Роль</th><th>Поездки</th><th>Доступ</th><th>Права</th></tr></thead><tbody>
@forelse($users as $user)
<tr><td><strong>{{ $user->name }}</strong><br>{{ $user->email }}</td><td><span class="chip {{ $user->suspended_at?'gold':'green' }}">{{ $user->suspended_at?'Заблокирован':($user->role==='admin'?'Администратор':'Активен') }}</span></td><td>{{ $user->trip_count }}<br><small>{{ $user->created_at }}</small></td><td>
@if($user->role!=='admin')<form method="post" action="{{ route('staff.block',$user->user_id) }}" data-confirm="{{ $user->suspended_at?'Разблокировать пользователя?':'Заблокировать пользователя?' }}">@csrf<select name="reason" aria-label="Причина изменения доступа" required><option value="">Причина</option><option value="spam">Спам</option><option value="abuse">Нарушение правил</option><option value="impersonation">Чужой профиль</option><option value="review">Пересмотр решения</option><option value="other">Другое</option></select><button class="soft" name="blocked"  value="{{ $user->suspended_at?0:1 }}">{{ $user->suspended_at?'Разблокировать':'Заблокировать' }}</button></form>@endif</td><td>
@if($user->role && !$user->suspended_at && $user->user_id!=auth()->id())
<details><summary>Изменить роль</summary><form method="post" action="{{ route('ra.role',$user->user_id) }}">@csrf<input type="password" name="current_password" required placeholder="Пароль администратора" autocomplete="current-password"><button name="role" value="{{ $user->role==='admin'?'user':'admin' }}">{{ $user->role==='admin'?'Снять права':'Назначить администратором' }}</button></form></details>@endif
</td></tr>
@empty<tr><td colspan="5">Никого не нашли</td></tr>@endforelse</tbody></table></div>
@include('roadai.parts.pages',['list'=>$users->fragment('members')])</section>
<section class="card stack" id="journeys"><h2>Поездки и модерация</h2><form class="row flow" action="{{ route('staff.home') }}#journeys"><label>Маршрут или водитель<input name="trip_q" maxlength="100" type="search" value="{{ $filters['trip_q']??'' }}"></label><label>Статус<select name="trip_state"><option value="">Все</option>@foreach(['overdue'=>'Требуют проверки','open'=>'Открыт набор','closed'=>'Набор закрыт','in_progress'=>'В пути','awaiting'=>'Ожидают подтверждения','disputed'=>'Открыт спор','done'=>'Завершены','cancelled'=>'Отменены'] as $key=>$name)<option value="{{ $key }}" @selected(($filters['trip_state']??'')===$key)>{{ $name }}</option>@endforeach</select></label><button>Найти</button></form><div class="tableWrap"><table><thead><tr><th>Маршрут</th><th>Водитель</th><th>Дата</th><th>Статус · заявки</th><th>Действие</th></tr></thead><tbody>
@forelse($trips as $trip)
<tr><td><a href="{{ route('ra.show',$trip) }}">№ {{ $trip->id }} · {{ $trip->title() }}</a></td><td>{{ $trip->owner->name }}</td><td>{{ $trip->departure }}</td><td>{{ $trip->phaseLabel() }} · {{ $trip->members_count }}</td><td>
@if(($filters['trip_state']??'')==='overdue' && $trip->state()==='active' && !$trip->departureTime()->addMinutes((int)$trip->minutes)->addHours(48)->isFuture())
<details><summary>Отменить после проверки</summary>
<form method="post" class="stack" action="{{ route('staff.cancel-overdue',$trip) }}" data-confirm="Подтверждаете отмену после проверки? Участники получат уведомление.">@csrf
<small>Только для поездок без открытого SOS и запроса подтверждения. Сначала свяжитесь с участниками.</small>
<select name="reason" required><option value="">Причина</option><option value="no_departure">Поездка не началась</option><option value="abandoned">Участники прекратили поездку</option></select>
<input type="password" name="current_password" required placeholder="Пароль администратора" autocomplete="current-password"><button>Подтвердить отмену</button>
</form></details>@endif
@if($trip->status==='open')<form method="post" action="{{ route('staff.hide',$trip) }}">@csrf<button class="soft">Снять с публикации</button></form>
@elseif(!$trip->started_at || $trip->completed_at || $trip->cancelled_at)<details><summary>Удалить поездку</summary><form method="post" action="{{ route('staff.destroy',$trip) }}" data-confirm="Удалить поездку и связанные данные навсегда?">@csrf @method('DELETE')
<p>Будут удалены заявки, переписка и отзывы поездки.</p><input type="password" name="current_password" required placeholder="Ваш пароль" autocomplete="current-password"><button class="danger">Удалить навсегда</button></form></details>@endif</td></tr>
@empty<tr><td colspan="5">Поездок пока нет</td></tr>@endforelse</tbody></table></div>
@include('roadai.parts.pages',['list'=>$trips->fragment('journeys')])</section>
<section class="card stack" id="arrival-disputes">
<h2>Споры по поездкам · {{ $arrivalDisputes->total() }}</h2>
@forelse($arrivalDisputes as $dispute)
<article class="tile stack">
<div class="row spread flow"><strong>{{ $dispute->trip->title() }}</strong><span class="chip">{{ $dispute->arrival_disputed_at->format('d.m H:i') }}</span></div>
<p>Пассажир: {{ $dispute->user->name }} · Водитель: {{ $dispute->trip->owner->name }}</p>
<p style="overflow-wrap:anywhere">{{ $dispute->arrival_dispute_reason }}</p>
<a href="{{ route('ra.show',$dispute->trip) }}">Открыть поездку</a>
<form class="row flow" method="post" action="{{ route('staff.arrival',$dispute->trip) }}">@csrf
<input type="hidden" name="member" value="{{ $dispute->id }}">
<button name="decision" value="confirmed">Подтвердить участие</button>
<button class="soft" name="decision" value="not_travelled">Участие не состоялось</button>
</form>
</article>
@empty<p>Открытых споров нет.</p>@endforelse
@include('roadai.parts.pages',['list'=>$arrivalDisputes->fragment('arrival-disputes')])
</section>
<section class="card stack" id="bookings"><h2>Заявки пассажиров</h2>
<form class="row flow" action="{{ route('staff.home') }}#bookings"><label>Статус<select name="request_state"><option value="">Все</option>@foreach(['pending'=>'На рассмотрении','accepted'=>'Приняты','declined'=>'Отклонены'] as $key=>$name)<option value="{{ $key }}" @selected(($filters['request_state']??'')===$key)>{{ $name }}</option>@endforeach</select></label><button>Показать</button></form>
<div class="tableWrap"><table><thead><tr><th>Поездка</th><th>Пассажир</th><th>Водитель</th><th>Статус</th><th>Дата заявки</th></tr></thead><tbody>
@forelse($bookings as $booking)
<tr><td><a href="{{ route('ra.show',$booking->trip_id) }}">№ {{ $booking->trip_id }} · {{ $booking->trip->title() }}</a></td><td>{{ $booking->user?->name??'Удалён' }}</td><td>{{ $booking->trip->owner?->name??'Удалён' }}</td><td>{{ match($booking->status){'pending'=>'На рассмотрении','accepted'=>'Принята','declined'=>'Отклонена',default=>$booking->status} }}</td><td>{{ $booking->created_at }}</td></tr>
@empty<tr><td colspan="5">Нет заявок</td></tr>@endforelse
</tbody></table></div>@include('roadai.parts.pages',['list'=>$bookings->fragment('bookings')])</section>
<div id="checks">@include('roadai.parts.moderation')</div>
<section id="reviews" class="card stack"><h2>Отзывы</h2>
@forelse($reviews as $review)<form method="post" action="{{ route('ra.delete',$review) }}" data-confirm="Удалить отзыв?" class="row spread flow">@csrf @method('DELETE')
<a href="{{ route('ra.show',$review->trip_id) }}">№ {{ $review->trip_id }}</a><span>{{ $review->rating }} ★ · {{ $review->comment }}</span><button class="soft">Удалить</button></form>
@empty<p>Отзывов пока нет</p>@endforelse
@include('roadai.parts.pages',['list'=>$reviews->fragment('reviews')])</section></div></div></div>
<section class="card stack" id="api-usage"><h2>Расход API</h2>
<details><summary>Отклик сервиса за сегодня</summary>
<p>Время обработки в VPut с учётом кеша. Ошибки включают отклонённые запросы и сбои.</p>
@forelse($metrics as $metric)
<div class="tile"><b>{{ $metric->operation }}</b> · запросов {{ $metric->calls }} · ошибок {{ $metric->errors }} · в среднем {{ round($metric->elapsed_ms/max(1,$metric->calls)) }} мс</div>
@empty<p>Запросов пока нет.</p>@endforelse</details>
<p>Планировщик · {{ Cache::get('vput:scheduler') ?: 'нет отметки за последние 15 минут' }}</p>
<div class="two">
@foreach(['ai'=>'roadai.ai_global_daily_limit','2gis'=>'roadplaces.daily','2gis_routing'=>'navigation.gis_daily_limit','tomtom'=>'navigation.tomtom_daily_limit','sms'=>'roadclub.sms_limit'] as $service=>$key)
@php($used=(int)($usage->where('day',today()->toDateString())->firstWhere('service',$service)?->requests??0))
@php($limit=(int)config($key))
<div class="tile"><b>{{ $service }}</b> · {{ $used }} / {{ $limit }} за сегодня @if($limit>0)<progress style="width:100%" value="{{ $used }}" max="{{ $limit }}"></progress><small>Осталось {{ max(0,$limit-$used) }}</small>@endif</div>
@endforeach</div><p>Учтённые серверные попытки и токены, сообщённые ИИ. Суммы в рублях проверяйте у поставщиков.</p>
<div class="tableWrap"><table><thead><tr><th>Дата</th><th>Сервис</th><th>Попытки</th><th>Токены</th></tr></thead><tbody>
@forelse($usage as $row)<tr><td>{{ $row->day }}</td><td>{{ $row->service }}</td><td>{{ $row->requests }}</td><td>{{ $row->tokens }}</td></tr>@empty<tr><td colspan="4">Нет записей.</td></tr>@endforelse
</tbody></table></div></section>
<section class="card stack" id="audit"><h2>Журнал действий администраторов</h2>
<div class="tableWrap"><table><thead><tr><th>Время</th><th>Администратор</th><th>Действие</th><th>Объект</th><th>Детали</th></tr></thead><tbody>
@forelse($audit as $event)<tr><td>{{ $event->created_at }}</td><td>{{ $event->actor_id ?? 'Консоль' }}</td><td>{{ $event->action }}</td><td>{{ $event->target_type }} №{{ $event->target_id }}</td><td>{{ $event->context }}</td></tr>
@empty<tr><td colspan="5">Нет записей.</td></tr>@endforelse
</tbody></table></div>{{ $audit->links() }}</section>
@endsection

