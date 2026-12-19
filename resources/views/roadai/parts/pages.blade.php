<div class="row spread">@if($list->previousPageUrl())<a href="{{ $list->previousPageUrl() }}">← Назад</a>@endif @if($list->nextPageUrl())<a href="{{ $list->nextPageUrl() }}">Далее →</a>@endif</div>
