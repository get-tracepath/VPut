<?php

namespace App\RoadAI\Http;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

final class RequestInput
{
    private const LISTS = [
        'staff.tolls.save' => ['prices'],
        'ra.drivers' => ['amenities', 'depart'],
        'ra.profile' => ['interests'],
        'ra.review' => ['tags'],
        'ra.places' => ['categories'],
    ];

    private const PAGES = ['page', 'requests', 'requests_page', 'trips', 'bookings', 'alerts', 'reports', 'reviews', 'audit', 'disputes'];

    private static function queryFields(Request $request): ?array
    {
        return match ($request->route()->getName()) {
            'ra.plan' => ['copy', 'vehicle', 'ai', 'avoid', 'stops'],
            'staff.tolls' => ['road', 'q', 'page'],
            'ra.account' => ['as', 'state', 'side', 'setup', 'requests', 'page'],
            'ra.people' => ['side', 'waiting', 'requests_page'],
            'ra.drivers' => ['from', 'to', 'date', 'seats', 'sort', 'max_price', 'depart', 'amenities', 'verified', 'page'],
            'ra.chats', 'ra.chat' => ['side', 'q', 'filter', 'page'],
            'ra.feed' => ['before', 'after'],
            'ra.notifications' => ['unread', 'page'],
            'ra.person' => ['page'],
            'ra.avatar', 'ra.carimage' => ['v'],
            'ra.vehicles' => ['q'],
            'ra.fuel-prices' => ['region'],
            'ra.admin', 'staff.home' => ['q', 'role_filter', 'trip_q', 'trip_state', 'request_state',
                'sos_state', 'report_state', 'page', 'trips', 'bookings', 'alerts', 'reports', 'reviews', 'audit', 'disputes'],
            'ra.show' => ['seats'],
            'ra.counts', 'ra.ai', 'staff.login' => [],
            // Public landing links may include campaign tags. Signed links use Laravel's signature check.
            default => null,
        };
    }

    public static function check(Request $request): void
    {
        $read = $request->isMethod('GET') || $request->isMethod('HEAD');
        // Laravel merges query parameters into validated form data by default.
        if (! $read && $request->query->count()) {
            self::invalid('query', 'Отправьте форму без дополнительных параметров в адресе.');
        }

        if (! $read && $request->isJson() && $request->getContent() !== '') {
            $payload = $request->getContent();
            if (strlen($payload) > 131072 || ! is_array(json_decode($payload, true, 16))) {
                self::invalid('query', 'Некорректный формат или размер запроса.');
            }
        }

        $allowed = $read ? self::queryFields($request) : null;
        if ($allowed !== null) {
            self::checkQuery((string) $request->server->get('QUERY_STRING'));
        }

        $lists = self::LISTS[$request->route()->getName()] ?? [];
        foreach ($request->all() as $key => $value) {
            if (in_array($key, ['constructor', 'prototype', '__proto__', '_error_bag'], true)) {
                self::invalid('query', 'Такое имя поля не поддерживается.');
            }
            if (! is_string($key) || ! preg_match('/^[a-zA-Z_][a-zA-Z0-9_-]{0,63}$/D', $key)) {
                self::invalid('query', 'Проверьте название параметра запроса.');
            }
            if ($allowed !== null && ! in_array($key, $allowed, true)) {
                self::invalid($key, 'Этот параметр нельзя указывать в адресе страницы.');
            }
            if ($read && in_array($key, self::PAGES, true)) {
                if (! is_string($value) || ! preg_match('/^[1-9][0-9]{0,5}$/D', $value)) {
                    self::invalid($key, 'Номер страницы должен быть целым числом от 1 до 999999.');
                }
            }
            if ($key === 'points' && $request->routeIs('ra.path', 'ra.store', 'ra.budget.quote')) {
                if (! is_array($value) || ! array_is_list($value) || count($value) > 12) {
                    self::invalid($key, 'Передайте список из 2–12 точек маршрута.');
                }
                foreach ($value as $index => $point) {
                    if (! is_array($point) || array_diff_key($point, array_flip(['name', 'lat', 'lon']))) {
                        self::invalid("points.$index", 'Проверьте название и координаты точки.');
                    }
                    self::checkItems("points.$index", $point);
                }
            } elseif (in_array($key, $lists, true) || ($key === 'bounds' && $request->routeIs('ra.map-catalog'))) {
                if (! is_array($value) || count($value) > 12 || (in_array($key, $lists, true) && ! array_is_list($value))) {
                    self::invalid($key, 'Передайте список значений в правильном порядке.');
                }
                self::checkItems($key, $value);
            } elseif (is_array($value) || (is_bool($value) && ! in_array($key, [
                'avoid', 'stops', 'weather', 'includeForecast', 'toll_known', 'waiting', 'enable', 'blocked',
                'personal_data', 'terms', 'accessible', 'remove_photo', 'remove_image', 'events', 'reviews', 'confirm_delete',
            ], true))) {
                self::invalid($key, 'Укажите одно значение подходящего типа.');
            }
        }
    }

    private static function checkQuery(string $query): void
    {
        // PHP keeps the last scalar value, while URLSearchParams.get reads the first.
        $seen = [];
        foreach (explode('&', $query) as $pair) {
            $name = urldecode(explode('=', $pair, 2)[0]);
            if ($name === '' || str_ends_with($name, '[]')) {
                continue;
            }
            if (isset($seen[$name])) {
                self::invalid('query', 'Один параметр указан несколько раз. Проверьте адрес страницы.');
            }
            $seen[$name] = true;
        }
    }

    private static function checkItems(string $key, array $items): void
    {
        foreach ($items as $item) {
            if (! is_null($item) && ! is_string($item) && ! is_int($item) && ! is_float($item)) {
                self::invalid($key, 'Проверьте формат значений в списке.');
            }
        }
    }

    private static function invalid(string $key, string $message): never
    {
        // Do not flash malformed input back into Blade fields.
        throw new HttpResponseException(self::error(request(), [$key => [$message]]));
    }

    public static function error(Request $request, array $errors)
    {
        $message = reset($errors)[0] ?? 'Проверьте заполненные поля.';
        if ($request->expectsJson()) {
            return response()->json(compact('message', 'errors'), 422);
        }

        return response()->view('errors.road', [
            'code' => 422, 'title' => 'Проверьте параметры запроса', 'messageText' => $message,
            'otherIssues' => array_slice(array_unique(\Illuminate\Support\Arr::flatten($errors)), 1),
        ], 422);
    }
}
