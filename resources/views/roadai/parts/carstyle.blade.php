<fieldset class="bodies"><legend>Тип кузова</legend>
@foreach(config('navigation.bodies') as $type=>$label)
<label><input name="body_type" type="radio" value="{{ $type }}" @checked(($auto?->body_type??'sedan')===$type)>
<span><img alt="" src="{{ asset('roadai-assets/bodies/'.$type.'.svg') }}">{{ $label }}</span></label>
@endforeach
</fieldset>
<label class="uploadCar">Фото автомобиля · по желанию<input name="image" type="file" accept="image/png,image/jpeg,image/webp"><small>JPG, PNG или WebP до 4 МБ. Фото видно только вам.</small></label>
@if($auto?->image_path)<label class="tick"><input name="remove_image" type="checkbox" value="1"> Удалить фото и показывать иконку</label>@endif
