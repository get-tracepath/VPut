# VPut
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
- tests/Feature/Road*Test.php — проверки. Тесты с RefreshDatabase работают только на отдельном MySQL 8.4 (mysql-test, БД vput_test).
  Запуск: sail up -d --wait mysql-test; sail artisan config:clear; sail artisan test.
  Рабочий том MySQL не используется, внешние HTTP-запросы должны быть имитированы.

## Жизненный цикл и доступ
- TripPolicy проверяет доступ к поездке, владельца и закрытие набора. Access сохраняет проверку роли и staff-сессии.
- completed_at фиксирует подтверждённое водителем завершение. Прошедшая дата сама по себе не подтверждает поездку; старые записи не меняются автоматически. Отзывы доступны участникам после подтверждения.
- SOS передаёт сигнал модератору или позволяет отправить SMS доверенному контакту; это не автоматический вызов экстренных служб.
- planner-budget.js содержит расчёт бюджета. Есть отдельный Node-тест.
- OSRM повторяет один временно неудачный запрос чтения (сетевой сбой или 502/503/504). SMS отправка не повторяется автоматически.
