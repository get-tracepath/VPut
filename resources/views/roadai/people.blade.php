@extends('roadai.layouts.app')
@section('title','Чаты и заявки')
@section('content')
@php($requests = request()->routeIs('ra.people'))
<section @class(['messenger', 'msRequests'=>$requests, 'msActive'=>isset($chat)]) aria-label="Чаты и заявки">
    @if($requests)
        <div class="rqTop">
            @include('roadai.parts.chat-tabs')
            @if(($side==='in'?$mine:$outgoing)->isNotEmpty() || $waiting)
            <a class="msBtn secondary" href="{{ route($side==='in'?'ra.plan':'ra.drivers') }}">
                <x-chat-icon :name="$side==='in'?'route':'search'"/>{{ $side==='in'?'Создать поездку':'Найти поездку' }}
            </a>
            @endif
        </div>
        @include('roadai.parts.request-workspace')
        <a class="rqPrivacy" href="{{ route('ra.privacy') }}"><x-chat-icon name="shield"/>Не передавайте данные карты в чате</a>
    @else
        <aside class="msSide">
            @include('roadai.parts.chat-tabs')
            @include('roadai.parts.threads')
            <a class="msSafety" title="Конфиденциальность" href="{{ route('ra.privacy') }}"><x-chat-icon name="shield"/>Не передавайте данные карты в чате</a>
        </aside>
    @endif
    @if(!$requests && isset($chat))
        @include('roadai.inbox.chat')
    @elseif(!$requests)
        <div class="msWelcome">
            <img width="200" height="120" src="{{ asset('roadai-assets/meet.svg') }}" alt="">
            @if($threads->isNotEmpty())
                <h1>Выберите диалог</h1>
                <p>Договоритесь о месте встречи, времени выезда и багаже.</p>
                @if($pending)
                    <a class="msBtn primary" href="{{ route('ra.people',['side'=>'in','waiting'=>1]) }}">Заявки без ответа <span>{{ $pending }}</span><x-chat-icon name="next"/></a>
                @else
                    <a class="msBtn secondary" href="{{ route('ra.notifications') }}">Уведомления <x-chat-icon name="next"/></a>
                @endif
            @else
                <h1>Обсудите поездку</h1>
                <p>Когда вы отправите или получите заявку, откроется личный чат с попутчиком.</p>
                <a class="msBtn secondary" href="{{ route('ra.people') }}"><x-chat-icon name="people"/>Перейти к заявкам</a>
            @endif
        </div>
    @endif
</section>
@endsection
