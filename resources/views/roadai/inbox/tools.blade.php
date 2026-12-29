<div class="row mailButtons" data-counts="{{ route('ra.counts') }}" data-last="{{ $inbox['last'] }}">
<a class="mailButton {{ request()->routeIs('ra.notifications')?'selected':'' }}" href="{{ route('ra.notifications') }}" title="Уведомления" aria-label="Уведомления">
<svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 10a7 7 0 0 1 14 0c0 3 1 5 2 7H3c1-2 2-4 2-7M10 20q2 3 4 0M12 2V1"/></svg>
<span class="counter" data-unread="alerts" aria-live="polite">{{ $inbox['alerts'] }}</span></a>
<a class="mailButton {{ request()->routeIs('ra.chats','ra.chat')?'selected':'' }}" href="{{ route('ra.chats') }}" title="Чаты" aria-label="Чаты">
<svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3C6 3 2 6 2 11c0 3 1 5 4 7l-1 4 6-3h1c6 0 10-3 10-8S18 3 12 3Z M7 11h.3m4.6 0h.3m4.6 0h.3"/></svg>
<span class="counter" data-unread="messages" aria-live="polite">{{ $inbox['messages'] }}</span></a>
</div>
