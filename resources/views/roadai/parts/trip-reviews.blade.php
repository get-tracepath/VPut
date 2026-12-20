@if($trip->completed_at && !$trip->cancelled_at && ($own || $me?->status==='accepted'))
<section class="lifecycle stack" id="reviews-trip">
<h3>Оцените поездку</h3>
@if(!$trip->reviewableParticipants()->contains(auth()->id()))
<p>Отзыв недоступен: ваше участие не подтверждено.</p>
@else
@php($targets=$trip->accepted()->map->user->push($trip->owner)->filter(fn($person)=>$person->id!=auth()->id() && $trip->reviewableParticipants()->contains($person->id) && !$reviewed->contains($person->id)))
@forelse($targets as $person)
<form method="post" class="stack tripReview" action="{{ route('ra.review',$trip) }}">@csrf
<input type="hidden" name="target_id" value="{{ $person->id }}">
<strong>{{ $person->name }} · {{ $person->id==$trip->user_id?'Водитель':'Пассажир' }}</strong>
<fieldset class="ratingField"><legend>Оценка</legend><div class="starOptions">
@foreach(range(1,5) as $i)
<label><input required type="radio" name="rating" value="{{ $i }}"><span>{{ $i }} ★</span></label>
@endforeach
</div></fieldset>
<fieldset class="ratingField"><legend>Что понравилось? (необязательно)</legend><div class="reviewTags">
@foreach(\App\Models\Review::TAGS as $tag)
@if($person->id==$trip->user_id || !in_array($tag,['Аккуратное вождение','Чистый автомобиль','Комфорт']))
<label><input type="checkbox" name="tags[]" value="{{ $tag }}"><span>{{ $tag }}</span></label>
@endif
@endforeach
</div></fieldset>
<label>Комментарий (необязательно)<textarea name="comment" maxlength="500" placeholder="Поделитесь впечатлениями"></textarea></label>
<button>Оставить отзыв</button>
</form>
@empty<p>Нет участников, которым ещё можно оставить отзыв.</p>@endforelse
@endif
</section>
@endif
