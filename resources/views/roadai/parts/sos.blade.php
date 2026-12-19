@if(($own||$me?->status==='accepted')&&!$trip->cancelled_at&&!$trip->completed_at)
@php
$contact=\App\RoadAI\Models\Identity::mine()->contact;
$sms='Мне нужна помощь. Свяжитесь со мной. Поездка '.$trip->departure.' '.$trip->leave_time.' · '.$trip->vehicle.' · '.implode(' → ',$trip->points->pluck('name')->all()).' https://yandex.ru/maps/?rtt=auto&rtext='.$trip->points->map(fn($p)=>$p->lat.','.$p->lon)->implode('~');
@endphp
<details class="tile"><summary>SOS · поделиться маршрутом</summary>
@if($contact)
<p>Получатель · {{ $contact['name'] }}. Проверьте текст и отправьте его в приложении SMS. Это не вызов экстренных служб.</p>
<textarea readonly rows="4" aria-label="Текст SOS">{{ explode(' https://',$sms)[0] }} · Ссылка на маршрут в Яндекс Картах</textarea>
<div class="row flow"><a class="btn danger" href="sms:{{ $contact['phone'] }}?body={{ rawurlencode($sms) }}">Открыть SMS</a><button type="button" class="soft" data-copy="{{ $sms }}">Скопировать текст</button></div>
@else<a href="{{ route('ra.account') }}#settings-panel">Добавьте доверенный контакт в кабинете →</a>@endif
<hr><p>При непосредственной опасности обращайтесь в местные экстренные службы. VPut не вызывает их автоматически. Ответ модератора не гарантирован.</p>
@if($distress && !$distress->resolved_at)
<p class="notice" role="status">Сигнал зарегистрирован. Ожидается обработка модератором.</p>
@else
@if($distress)<p class="notice" role="status">Предыдущий сигнал обработан модератором. Это не подтверждение оказания помощи.</p>@endif
<form action="{{ route('ra.signal',$trip) }}" method="post">@csrf<button class="danger">Сообщить модератору SOS</button></form>
@endif</details>
@endif
