@push('head')<link rel="stylesheet" href="{{ asset('roadai-assets/css/atlas.css') }}">@endpush
<div id="catalog" data-url="{{ route('ra.vehicles') }}" class="stack">
<label>Поиск по каталогу<input type="search" id="carQuery" placeholder="Например, Toyota Camry 2022" maxlength="70" autocomplete="off"></label>
<small id="carState" role="status">Введите марку и модель латиницей. Можно добавить год и объём двигателя.</small>
<div id="carOptions"></div>
<label>Режим расхода<select id="cycle" disabled><option value="mixed">Смешанный</option><option value="highway">Трасса</option><option value="city">Город</option></select></label>
<strong id="tenLitres"></strong>
<small>Источник — <a href="https://open.canada.ca/data/en/dataset/98f1a129-f628-4ce4-b24d-6f16bf24dd64" target="_blank" rel="noopener">NRCan, Канада</a>. Проверьте комплектацию и требуемое октановое число по инструкции автомобиля. Можно ввести свои данные.</small>
</div>
@push('scripts')<script type="module" src="{{ asset('roadai-assets/js/catalog.js?v=2') }}"></script>@endpush
