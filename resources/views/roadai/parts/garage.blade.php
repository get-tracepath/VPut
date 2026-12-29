<section class="stack" id="garage">
<div class="row spread flow"><h1>Гараж <small>{{ $cars->count() }}</small></h1>
@if(count($cars))<button type="button" id="newVehicle">＋ Добавить авто</button>@endif</div>
@foreach($cars as $car)
<article class="vehicle card">
<img width="142" height="60" alt="" class="{{ $car->image_path?'portraitCar':'' }}" src="{{ $car->image_path?route('ra.carimage',$car):asset('roadai-assets/bodies/'.($car->body_type??'sedan').'.svg') }}">
<div class="stack"><small>{{ config('navigation.bodies')[$car->body_type]??'Автомобиль' }}</small>
<h2>{{ $car->model }}</h2><div class="row flow"><b>{{ $car->fuel }}</b> · {{ (float)$car->consumption }} л/100 км</div>
<a href="{{ route('ra.plan',['vehicle'=>$car->id]) }}">Построить маршрут →</a></div>
<details><summary>Изменить вид</summary>
<form class="stack" method="post" enctype="multipart/form-data" action="{{ route('ra.carstyle',$car) }}">@csrf
@include('roadai.parts.carstyle',['auto'=>$car])
<button>Сохранить вид</button></form>
<form class="eraseCar" method="post" action="{{ route('ra.remove',$car) }}">@csrf @method('DELETE')<button class="link">Удалить автомобиль</button></form>
</details></article>
@endforeach
<details id="newCar" class="card" @if(!count($cars)||$errors->hasAny(['model','image','consumption','fuel','body_type'])) open @endif>
<summary>Добавить автомобиль</summary>
<form class="stack" action="{{ route('ra.car') }}" method="post" enctype="multipart/form-data">@csrf
@include('roadai.parts.carstyle',['auto'=>null])
@include('roadai.parts.catalog')
<label>Марка и модель<input name="model" maxlength="100" placeholder="Например, Kia Rio" required value="{{ old('model') }}"></label>
<div class="two"><label>Топливо<input name="fuel" placeholder="Тип топлива" value="{{ old('fuel') }}" required maxlength="30"></label>
<label>Расход, л/100 км<input name="consumption" placeholder="0" type="number" step=".01" min=".1" max="60" required value="{{ old('consumption') }}"></label></div>
<button>Добавить в гараж</button></form></details>
</section>
