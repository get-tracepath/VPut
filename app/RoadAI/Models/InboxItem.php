<?php

namespace App\RoadAI\Models;

use App\Models\Trip;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class InboxItem extends Model
{
    protected $table = 'ra_inbox';

    protected $fillable = ['trip_id', 'user_id', 'sender_id', 'member_id', 'kind', 'body', 'read_at'];

    protected $hidden = ['body'];

    protected $casts = ['body' => 'encrypted', 'read_at' => 'datetime'];

    public function trip()
    {
        return $this->belongsTo(Trip::class);
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function scopeMine($q)
    {
        return $q->where('user_id', auth()->id());
    }

    public function scopeAlerts($q)
    {
        return $q->where('kind', '!=', 'message');
    }

    public function headline(): string
    {
        return match ($this->kind) {
            'passenger_arrived' => 'Пассажир сообщил о прибытии. Проверьте статус поездки',
            'late_arrival' => 'Вы уже приехали? Обновите статус поездки',
            'depart_due' => 'Время выезда прошло. Начните поездку или отмените её',
            'invitation' => 'Водитель приглашает вас в поездку',
            'match' => 'По вашему запросу появилась поездка',
            'proposal' => 'Новая идея для путешествия',
            'request' => 'Новая заявка',
            'accepted' => 'Вас приняли в поездку',
            'declined' => 'Заявка отклонена',
            'cancelled' => 'Поездка отменена',
            'withdrawn' => 'Заявка отозвана',
            'closed' => 'Набор завершён, заявка не принята',
            'review' => 'Новый отзыв',
            'trip_started' => 'Поездка началась',
            'arrival_requested' => 'Подтвердите прибытие',
            'arrival_reminder' => 'Напоминание: подтвердите прибытие',
            'arrival_confirmed' => 'Пассажир подтвердил прибытие',
            'arrival_disputed' => 'Пассажир сообщил о проблеме',
            'arrival_resolved' => 'Модератор рассмотрел обращение',
            'trip_completed' => 'Поездка завершена',
            default => 'Уведомление',
        };
    }

    public static function totals(): array
    {
        $items = self::mine()->whereNull('read_at')->selectRaw('kind, count(*) as amount')->groupBy('kind')->pluck('amount', 'kind');
        $messages = (int) $items->pull('message', 0);

        return ['alerts' => (int) $items->sum(), 'messages' => $messages, 'last' => (int) self::mine()->max('id')];
    }
}

