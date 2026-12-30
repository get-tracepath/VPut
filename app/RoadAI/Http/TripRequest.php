<?php

namespace App\RoadAI\Http;

use App\RoadAI\Services\RouteEnds;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TripRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public static function points(): array
    {
        return [
            'points' => ['required', 'array', 'list', 'min:2', 'max:12', RouteEnds::check(...)],
            'points.*' => 'array:name,lat,lon',
            'points.*.name' => 'required|string|max:140',
            'points.*.lat' => 'required|numeric|between:-85,85',
            'points.*.lon' => 'required|numeric|between:-180,180',
        ];
    }

    public function messages(): array
    {
        return ['departure.before' => 'Проверьте год выезда.', 'points.0.name.required' => 'Укажите город отправления.', 'points.*.name.required' => 'Укажите название точки.', 'points.*.lat.required' => 'Выберите точку на карте или город из списка.', 'points.*.lon.required' => 'Выберите точку на карте или город из списка.', 'leave_time.date_format' => 'Проверьте время выезда.', 'departure.required' => 'Укажите дату выезда.'];
    }

    public static function budgetRules(bool $electric = false): array
    {
        $money = 'required|numeric|decimal:0,2|between:0,1000000';

        return [
            'km' => 'required|numeric|decimal:0,3|between:0.01,20000', 'crew' => 'required|integer|between:1,20',
            'consumption' => 'required|numeric|decimal:0,2|between:0.1,60', 'factor' => 'required|numeric|decimal:0,2|between:0.5,2',
            'price' => 'required|numeric|decimal:0,2|between:'.($electric ? '0' : '0.01').',500',
            'days' => 'required|integer|between:1,365', 'rooms' => 'required|integer|between:1,20',
            'nights' => 'required|integer|min:0|lte:days',
            'night' => $money, 'food' => $money, 'toll' => $money, 'extra' => $money,
        ];
    }

    public function rules(): array
    {
        $options = [];
        foreach (config('roadclub.options') as $k => $option) {
            $options[$k] = ['required', 'string', Rule::in($option[1])];
        }

        return self::points() + self::budgetRules(\App\RoadAI\Services\Energy::electric($this->input('fuel'))) + $options + [
            'publish_seats' => 'nullable|integer|between:1,12', 'leave_time' => 'required|date_format:H:i', 'driver_note' => 'nullable|string|max:500',
            'request_id' => 'nullable|uuid', 'key' => 'nullable|uuid',
            'minutes' => 'required|integer|between:1,60000',
            'departure' => 'required|date_format:Y-m-d|before:9999-01-01',
            'departure_zone' => 'sometimes|string|timezone',
            'capacity' => 'sometimes|integer|between:1,20',
            'vehicle' => 'required|string|max:100', 'fuel' => 'required|string|max:30', 'car_id' => 'nullable|integer|min:1|max_digits:18',
            'toll_known' => 'sometimes|boolean',
            'toll_category' => 'required_with:toll_payment|integer|between:1,4',
            'toll_payment' => 'required_with:toll_category|string|in:cash,m11,tpass,ev,other',
        ];
    }
}


