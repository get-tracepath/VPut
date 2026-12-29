@push('head')<link rel="stylesheet" href="{{ asset('roadai-assets/css/atlas.css') }}">@endpush
<div id="catalog" data-url="{{ route('ra.vehicles') }}" class="stack">
<label>Поиск по каталогу<input type="search" id="carQuery" placeholder="Camry 1989 или Nissan Leaf" maxlength="70" autocomplete="off"></label>
<small id="carState" role="status">Добавьте год для точного поиска. Для редких моделей доступен ручной ввод.</small>
<div id="carOptions"></div>
<label>Режим расхода<select id="cycle" disabled><option value="mixed">Смешанный</option><option value="highway">Трасса</option><option value="city">Город</option></select></label>
<strong id="tenLitres"></strong>
<small>Данные — <a href="https://open.canada.ca/data/en/dataset/98f1a129-f628-4ce4-b24d-6f16bf24dd64" target="_blank" rel="noopener">NRCan</a> и <a href="https://www.fueleconomy.gov/feg/download.shtml" rel="noopener" target="_blank">EPA</a> (с 1984 года). Проверьте комплектацию и требуемое октановое число по инструкции автомобиля. Можно ввести свои данные.</small>
</div>
@push('scripts')<script type="module" src="{{ asset('roadai-assets/js/catalog.js?v=4') }}"></script>@endpush
