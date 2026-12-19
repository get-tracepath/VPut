# VPut

Планирование автопутешествий, поиск поездок, заявок и попутчиков. Laravel 12, PHP 8.4, MySQL 8.4, Blade, JavaScript, CSS, Laravel Sail.

## Локальный запуск

В корне backend, после установки Composer-зависимостей и настройки локального .env:

```bash
./vendor/bin/sail up -d
./vendor/bin/sail artisan migrate
```

Сайт: http://localhost:8001 · phpMyAdmin: http://localhost:8083. Секреты и рабочие данные не хранятся в Git.

## Тестирование

Тесты используют отдельный MySQL 8.4, отдельную БД vput_test, ограниченного пользователя и временное хранилище без доступа к рабочему тому.

```bash
./vendor/bin/sail up -d --wait mysql-test
./vendor/bin/sail artisan config:clear
./vendor/bin/sail artisan test
```

Не используйте migrate:fresh для рабочей БД. Внешние HTTP-запросы тестов должны быть имитированы. GitHub Actions запускает тесты на отдельном MySQL.

Документация: [архитектура](docs/PROJECT.md), [задачи](docs/TASKS.md), [правила](AGENTS.md).
