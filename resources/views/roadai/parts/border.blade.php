@if($trip->crosses)
<div class="borderWarning" role="alert">⚠ Маршрут пересекает границу. Не забудьте загранпаспорт и необходимые документы/визы.</div>
@elseif(is_null($trip->crosses))
<small>Пересечение границ не проверено. Уточните требования перед выездом.</small>
@endif
