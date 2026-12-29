<div class="row inboxTools">
@include('roadai.inbox.tools',['inbox'=>$inbox??\App\RoadAI\Models\InboxItem::totals()])
<a class="myAccount row" aria-label="Личный кабинет" title="Личный кабинет" href="{{ route('ra.account') }}"><span class="headerName">{{ auth()->user()->name }}</span>
@php($headerPhoto = \App\RoadAI\Models\Identity::whereKey(auth()->id())->value('photo'))
@if($headerPhoto && \Illuminate\Support\Facades\Storage::disk('local')->exists($headerPhoto))
<img width="40" height="40" class="headerAvatar" alt="" src="{{ route('ra.avatar',auth()->user()) }}?v={{ substr(hash('sha256',$headerPhoto),0,16) }}">
@else
<b class="avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name,0,1)) }}</b>
@endif
</a></div>
