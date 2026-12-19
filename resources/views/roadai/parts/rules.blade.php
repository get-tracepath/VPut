<div class="rules">
@foreach($trip->conditions??[] as $key=>$option)
<span><b aria-hidden="true">{{ ['pets'=>'🐾','smoke'=>'🚬','luggage'=>'🧳','talk'=>'💬','music'=>'♫','ac'=>'❄','seat'=>'🧸','company'=>'◎'][$key]??'' }}</b> {{ $option }}</span>
@endforeach
</div>
@if($trip->driver_note)<p class="driverNote">{{ $trip->driver_note }}</p>@endif
