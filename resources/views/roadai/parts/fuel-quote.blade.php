<div class="fuelQuote" data-fuel-quote data-url="{{ route('ra.fuel-prices') }}" data-fuel="{{ $fuelField }}" data-price="{{ $priceField }}">
@if($fuelField==='fuel')
<label>Марка для расчёта<select data-grade>
<option value="">Выберите марку</option>
@foreach(['92'=>'АИ-92','95'=>'АИ-95','98'=>'АИ-98','100'=>'АИ-100','diesel'=>'Дизель'] as $grade=>$label)<option value="{{ $grade }}">{{ $label }}</option>@endforeach
</select></label>
@endif
<label>Регион цен<select data-region>
@foreach(\App\RoadAI\Services\FuelPrices::REGIONS as $key=>$name)<option value="{{ $key }}">{{ $name }}</option>@endforeach
</select></label>
<div class="stack"><small role="status">Выберите марку топлива. Цена доступна для редактирования.</small><a data-source href="https://wherefuel.ru/news/ceny" target="_blank" rel="noopener noreferrer">Источник: ГдеТопливо</a></div>
<button type="button" class="soft" data-quote>Обновить цену</button>
</div>

