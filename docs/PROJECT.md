# RoadAI
Планирование автопутешествий и поиск попутчиков. Корень репозитория — backend.
Laravel 12, PHP 8.4, MySQL 8.4, Sail (app), Blade, JS и CSS без сборки для RoadAI.
Локально — sail up -d, http://localhost:8001/roadai

## Где искать
- routes/web.php и routes/roadai*.php — веб-маршруты.
- app/RoadAI/Http — контроллеры и проверки доступа.
- app/Models и app/RoadAI/Models — модели. database/migrations — схема.
- app/RoadAI/Services — сервисы ниже.
- IdentityController и PhoneCode — авторизация и SMS.
- RoadNetwork — маршруты OSRM и TomTom. Яндекс Карты — отображение.
- Places, PlaceInfo — OSM и архив resources/roadai/ural.json.
- TwoGis — опциональный справочник. Gemini и TripWeather — помощник.
- Budget и VehicleCatalog — расходы и автомобили.
- resources/views/roadai — страницы, layouts и parts.
- public/roadai-assets — JS, CSS и SVG. guide.css — общие стили.
- tests/Feature/Road*Test.php — проверки. Перед тестами с RefreshDatabase
  проверь изоляцию SQLite :memory: и отсутствие кэша конфигурации.
