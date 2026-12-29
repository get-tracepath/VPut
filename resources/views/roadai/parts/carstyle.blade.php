<fieldset class="bodies"><legend>Тип кузова</legend>
@foreach(config('navigation.bodies') as $type=>$label)
<label><input name="body_type" type="radio" value="{{ $type }}" @checked(($auto?->body_type??null)===$type)>
<span><img width="142" height="60" alt="" src="{{ asset('roadai-assets/bodies/'.$type.'.svg') }}">{{ $label }}</span></label>
@endforeach
</fieldset>
@include('roadai.parts.photo',['field'=>'image','remove'=>'remove_image','url'=>$auto?->image_path?route('ra.carimage',$auto):null,'caption'=>'Фото автомобиля'])
