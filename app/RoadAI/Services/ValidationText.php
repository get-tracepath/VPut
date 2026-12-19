<?php

namespace App\RoadAI\Services;

final class ValidationText
{
    public static function apply(): void
    {
        $lines = ['required' => 'Заполните это поле.', 'required_with' => 'Заполните связанное поле.', 'required_if' => 'Заполните это поле.', 'string' => 'Введите текст.', 'numeric' => 'Введите число.', 'integer' => 'Введите целое число.', 'decimal' => 'Укажите не более двух знаков после запятой.', 'in' => 'Выберите значение из списка.', 'email' => 'Проверьте адрес почты.', 'date_format' => 'Неверный формат даты или времени.', 'after_or_equal' => 'Выберите сегодня или более позднюю дату.', 'before' => 'Укажите прошедшую дату.', 'after' => 'Укажите дату после :date.', 'max.string' => 'Не более :max символов.', 'min.string' => 'Не менее :min символов.', 'min.numeric' => 'Минимум — :min.', 'max.numeric' => 'Максимум — :max.', 'between.numeric' => 'Допустимые значения от :min до :max.', 'lte.numeric' => 'Ночей не может быть больше, чем дней.', 'max.file' => 'Максимальный размер — 3 МБ.', 'mimetypes' => 'Выберите JPG, PNG или WebP.', 'dimensions' => 'Проверьте изображение. Максимум 4096 × 4096.', 'uploaded' => 'Файл не загружен. Проверьте размер и лимит PHP.', 'file' => 'Выберите файл.', 'current_password' => 'Пароль не подходит.', 'max.array' => 'Не более :max элементов.', 'min.array' => 'Не менее :min элементов.', 'boolean' => 'Выберите допустимое значение.', 'regex' => 'Проверьте формат поля.', 'distinct' => 'Удалите повторяющиеся значения.', 'confirmed' => 'Пароли не совпадают.', 'different' => 'Значения должны отличаться.', 'uuid' => 'Обновите маршрут.'];
        foreach ($lines as $k => $v) {
            $text['validation.'.$k] = $v;
        }
        app('translator')->addLines($text, app()->getLocale());
    }
}
