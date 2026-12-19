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
<hr><p>Сигнал модератору попадёт в панель сайта. Ответ не гарантирован. Это не вызов экстренных служб.</p>
<form action="{{ route('ra.signal',$trip) }}" method="post">@csrf<button class="danger">Сообщить модератору SOS</button></form></details>
@endif
