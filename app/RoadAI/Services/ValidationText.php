<?php

namespace App\RoadAI\Services;

final class ValidationText
{
    private const FIELDS = [
        'name' => 'Имя', 'surname' => 'Фамилия', 'email' => 'Почта', 'password' => 'Пароль',
        'current_password' => 'Текущий пароль', 'password_confirmation' => 'Повтор пароля',
        'otp' => 'Код подтверждения', 'phone' => 'Телефон', 'birthday' => 'Дата рождения',
        'contact_name' => 'Имя контакта', 'contact_number' => 'Телефон контакта', 'gender' => 'Пол',
        'bio' => 'О себе', 'picture' => 'Фото профиля', 'image' => 'Фото машины', 'role' => 'Роль',
        'from' => 'Откуда', 'to' => 'Куда', 'date' => 'Дата поездки', 'seats' => 'Места',
        'max_price' => 'Максимальная цена за место', 'sort' => 'Сортировка', 'q' => 'Поиск',
        'city' => 'Город', 'interests' => 'Интересы', 'lodging' => 'Ночлег', 'pace' => 'Темп',
        'budget' => 'Бюджет', 'departure' => 'Дата выезда', 'leave_time' => 'Время выезда',
        'points' => 'Маршрут', 'km' => 'Расстояние, км', 'minutes' => 'Время в пути, мин',
        'points.*.name' => 'Название точки', 'points.*.lat' => 'Широта', 'points.*.lon' => 'Долгота',
        'car_id' => 'Моя машина', 'model' => 'Модель', 'vehicle' => 'Автомобиль', 'fuel' => 'Топливо',
        'consumption' => 'Расход топлива', 'factor' => 'Коэффициент расхода', 'price' => 'Цена топлива',
        'capacity' => 'Мест с водителем', 'departure_zone' => 'Часовой пояс выезда',
        'crew' => 'Участники', 'days' => 'Дни', 'rooms' => 'Номера', 'nights' => 'Ночи',
        'night' => 'Цена за ночь', 'food' => 'Питание', 'toll' => 'Платные дороги', 'extra' => 'Прочие расходы',
        'publish_seats' => 'Свободные места', 'driver_note' => 'Комментарий водителя',
        'passenger_note' => 'Комментарий пассажира', 'status' => 'Статус', 'member' => 'Заявка',
        'target_id' => 'Участник поездки', 'rating' => 'Оценка', 'comment' => 'Отзыв',
        'reason' => 'Причина', 'decision' => 'Решение', 'action' => 'Действие', 'body' => 'Сообщение',
        'prompt' => 'Вопрос помощнику', 'category' => 'Категория', 'kind' => 'Тип', 'id' => 'Идентификатор',
        'copy' => 'Копия поездки', 'thread' => 'Диалог', 'side' => 'Раздел', 'state' => 'Статус поездки',
        'trip_q' => 'Поиск поездок', 'trip_state' => 'Статус поездки', 'role_filter' => 'Роль пользователя',
        'sos_state' => 'Статус SOS', 'report_state' => 'Статус жалобы', 'request_state' => 'Статус заявки',
        'depart' => 'Время выезда', 'depart.*' => 'Время выезда', 'amenities' => 'Условия', 'amenities.*' => 'Условия',
        'tags' => 'Метки отзыва', 'tags.*' => 'Метка отзыва', 'interests.*' => 'Интересы',
        'categories' => 'Категории', 'categories.*' => 'Категория', 'body_type' => 'Тип кузова',
        'bounds' => 'Область карты', 'bounds.west' => 'Западная граница', 'bounds.east' => 'Восточная граница',
        'bounds.south' => 'Южная граница', 'bounds.north' => 'Северная граница',
        'west' => 'Западная граница', 'east' => 'Восточная граница', 'north' => 'Северная граница', 'south' => 'Южная граница',
        'region' => 'Регион', 'section' => 'Участок пути', 'span' => 'Число участков', 'ref' => 'Ссылка на место',
        'source' => 'Источник', 'before' => 'Начало истории', 'after' => 'Конец истории', 'through' => 'Последнее сообщение',
        'return_to' => 'Страница возврата', 'page' => 'Страница', 'as' => 'Роль в поездке', 'filter' => 'Фильтр', 'lat' => 'Широта', 'lon' => 'Долгота',
    ];

    public static function apply(): void
    {
        $lines = [
            'required' => 'Заполните поле «:attribute».',
            'required_with' => 'Заполните связанное поле «:attribute».',
            'required_if' => 'Заполните поле «:attribute».',
            'required_without' => 'Укажите значение в поле «:attribute».',
            'string' => 'В поле «:attribute» нужен текст.',
            'numeric' => 'В поле «:attribute» введите число.',
            'integer' => 'В поле «:attribute» введите целое число.',
            'decimal' => 'В поле «:attribute» укажите не более двух знаков после запятой.',
            'custom.km.decimal' => 'Укажите расстояние с точностью до трёх знаков после запятой.',
            'digits' => 'Укажите ровно :digits цифр.',
            'max_digits' => 'Укажите не более :max цифр.',
            'in' => 'Выберите допустимое значение поля «:attribute».',
            'email' => 'Проверьте адрес почты.',
            'date' => 'Введите дату.',
            'timezone' => 'Выберите часовой пояс выезда из списка.',
            'date_format' => 'Проверьте формат поля «:attribute».',
            'after_or_equal' => 'Выберите сегодня или более позднюю дату.',
            'before' => 'Укажите прошедшую дату.',
            'after' => 'Укажите дату после :date.',
            'max.string' => 'В поле «:attribute» допускается не более :max символов.',
            'min.string' => 'В поле «:attribute» нужно не менее :min символов.',
            'min.numeric' => 'Минимальное значение поля «:attribute» — :min.',
            'max.numeric' => 'Максимальное значение поля «:attribute» — :max.',
            'between.numeric' => 'В поле «:attribute» укажите число от :min до :max.',
            'lte.numeric' => 'Ночей не может быть больше, чем дней.',
            'gt.numeric' => 'Проверьте границы выбранной области карты.',
            'max.file' => 'Максимальный размер — 3 МБ.',
            'mimetypes' => 'Выберите JPG, PNG или WebP.',
            'dimensions' => 'Проверьте изображение. Максимум 4096 × 4096.',
            'uploaded' => 'Файл не загружен. Проверьте размер и повторите попытку.',
            'file' => 'Выберите файл.',
            'current_password' => 'Пароль не подходит.',
            'array' => 'Проверьте список значений поля «:attribute».',
            'list' => 'Передайте значения списка по порядку.',
            'max.array' => 'Выберите не более :max элементов.',
            'min.array' => 'Выберите не менее :min элементов.',
            'boolean' => 'Выберите допустимое значение переключателя.',
            'regex' => 'Проверьте формат поля «:attribute».',
            'distinct' => 'Удалите повторяющиеся значения.',
            'confirmed' => 'Пароли не совпадают.',
            'different' => 'Значения должны отличаться.',
            'uuid' => 'Обновите маршрут.',
            'prohibits' => 'Выберите только одно направление прокрутки.',
            'accepted' => 'Подтвердите действие.',
            'unique' => 'Это значение уже используется.',
            'exists' => 'Выберите доступное значение.',
        ];
        foreach (self::FIELDS as $key => $label) {
            $lines['attributes.'.$key] = $label;
        }
        foreach (config('roadclub.options') as $key => [$label]) {
            $lines['attributes.'.$key] = $label;
        }
        foreach ($lines as $k => $v) {
            $text['validation.'.$k] = $v;
        }
        app('translator')->addLines($text, app()->getLocale());
    }
}
