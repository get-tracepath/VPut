<section class="card stack"><h2>Проверка водительских прав</h2>
<p>Сверьте оригинал документа с человеком, именем, датой рождения и фото в профиле. Не запрашивайте сканы или номера документов в чате.</p>
@forelse(\App\RoadAI\Models\Identity::with('user')->where('license','pending')->limit(50)->get() as $idn)
@foreach(['license'=>'Водительское удостоверение'] as $kind=>$label)
@if($idn->$kind==='pending')
<form class="row flow tile" method="post" action="{{ route('ra.moderate') }}">@csrf
<a href="{{ route('ra.person',$idn->user_id) }}">{{ $idn->user->name }} · {{ $idn->birthday?->format('d.m.Y') }}</a><b>{{ $label }}</b>
<input type="hidden" name="id" value="{{ $idn->user_id }}"><input type="hidden" name="kind" value="{{ $kind }}">
<button name="decision" value="approved">Оригинал сверен</button><button class="soft" name="decision" value="rejected">Отклонить</button>
</form>
@endif
@endforeach
@empty<p class="vacant">Ожидающих заявок нет.</p>@endforelse
<h2>Жалобы</h2>
<form class="row flow" action="{{ route('staff.home') }}#checks"><label>Статус<select name="report_state"><option value="open" @selected(($filters['report_state']??'open')==='open')>Открытые</option><option value="resolved" @selected(($filters['report_state']??'')==='resolved')>Обработанные</option></select></label><button>Показать</button></form>
<div class="tableWrap"><table><thead><tr><th>Отправитель</th><th>Получатель</th><th>Причина</th><th>Решение</th></tr></thead><tbody>
@forelse($reports as $report)
<tr><td><a href="{{ route('ra.person',$report->user_id) }}">№ {{ $report->user_id }}</a></td><td><a href="{{ route('ra.person',$report->target_id) }}">№ {{ $report->target_id }}</a></td>
<td>@if($report->urgent)<b class="chip">Срочно</b>@endif {{ $report->reason }}
<small>Модератор · {{ $report->assigned_to??'не назначен' }}</small>
@if(!$report->resolved_at)<form method="post" action="{{ route('staff.assign',$report->id) }}">@csrf
<select name="urgent" aria-label="Приоритет"><option value="0">Обычная</option><option value="1" @selected($report->urgent)>Срочная</option></select>
<button class="soft">Взять в работу</button></form>@endif</td><td>@if($report->resolved_at)Обработана {{ $report->resolved_at }} · {{ ['confirmed'=>'Подтверждена','dismissed'=>'Не подтверждена','duplicate'=>'Дубликат'][$report->outcome]??'Другое' }}@else<form method="post" action="{{ route('ra.moderate') }}">@csrf
<select name="outcome" aria-label="Результат" required><option value="">Решение</option><option value="confirmed">Подтверждена</option><option value="dismissed">Не подтверждена</option><option value="duplicate">Дубликат</option><option value="other">Другое</option></select>
<input type="hidden" name="kind" value="report"><input type="hidden" name="id" value="{{ $report->id }}"><button class="soft" name="decision" value="resolved">Завершить рассмотрение</button></form>@endif</td></tr>
@empty<tr><td colspan="4">Открытых жалоб нет</td></tr>@endforelse</tbody></table></div>@include('roadai.parts.pages',['list'=>$reports->fragment('checks')])</section>

