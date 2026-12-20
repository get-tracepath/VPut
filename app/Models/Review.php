<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Review extends Model
{
    protected $table = 'ra_reviews';

    protected $fillable = ['trip_id', 'author_id', 'target_id', 'rating', 'comment', 'tags'];

    protected $casts = ['tags' => 'array'];

    public const TAGS = [
        'Пунктуальность', 'Аккуратное вождение', 'Чистый автомобиль', 'Приятное общение', 'Комфорт', 'Ответственность',
    ];
}
