<section class="card stack"><h2>Очная проверка</h2>
<p>Сверьте оригинал документа с человеком, именем, датой рождения и фото в профиле. Не запрашивайте сканы или номера документов в чате.</p>
@forelse(\App\RoadAI\Models\Identity::with('user')->where('passport','pending')->orWhere('license','pending')->limit(50)->get() as $idn)
@foreach(['passport'=>'Паспорт','license'=>'Водительское удостоверение'] as $kind=>$label)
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
@forelse(DB::table('ra_reports')->whereNull('resolved_at')->oldest()->limit(50)->get() as $report)
<form class="stack tile" method="post" action="{{ route('ra.moderate') }}">@csrf
<div><a href="{{ route('ra.person',$report->user_id) }}">От №{{ $report->user_id }}</a> → <a href="{{ route('ra.person',$report->target_id) }}">На №{{ $report->target_id }}</a></div>
<p>{{ $report->reason }}</p>
<input type="hidden" name="kind" value="report"><input type="hidden" name="id" value="{{ $report->id }}"><button class="soft" name="decision" value="resolved">Завершить рассмотрение</button></form>
@empty<p class="vacant">Открытых жалоб нет.</p>@endforelse</section>
