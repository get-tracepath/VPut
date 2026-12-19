<?php

namespace App\RoadAI\Services;

final class PersonName
{
    public static function rules(): array
    {
        return ['bail', 'required', 'string', 'max:39', "regex:/^\\p{L}+(?:[ ’'‐-]\\p{L}+)*$/uD"];
    }

    public static function messages(): array
    {
        return ['surname.required' => 'Укажите фамилию.', 'name.required' => 'Укажите имя.', 'surname.regex' => 'В фамилии допустимы буквы, дефис, апостроф и пробел.', 'name.regex' => 'В имени допустимы буквы, дефис, апостроф и пробел.', 'name.max' => 'До 39 символов.', 'surname.max' => 'До 39 символов.'];
    }

    public static function join(array $data): string
    {
        return trim($data['name']).' '.trim($data['surname']);
    }
}
