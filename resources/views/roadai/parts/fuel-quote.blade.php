<div class="fuelQuote" data-fuel-quote data-url="{{ route('ra.fuel-prices') }}" data-fuel="{{ $fuelField }}" data-price="{{ $priceField }}">
<label>Регион цен<select data-region>
@foreach(\App\RoadAI\Services\FuelPrices::REGIONS as $key=>$name)<option value="{{ $key }}">{{ $name }}</option>@endforeach
</select></label>
<div class="stack"><small role="status">Выберите марку топлива. Цена доступна для редактирования.</small><a data-source href="https://wherefuel.ru/news/ceny" target="_blank" rel="noopener noreferrer">Источник: ГдеТопливо</a></div>
<button type="button" class="soft" data-quote>Обновить цену</button>
</div>
