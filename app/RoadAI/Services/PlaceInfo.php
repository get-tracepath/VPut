<?php

namespace App\RoadAI\Services;

final class PlaceInfo
{
    public static function read(array $tags, array $row): array
    {
        $get = function (string ...$keys) use ($tags) {
            foreach ($keys as $key) {
                if (is_string($tags[$key] ?? null) && trim($tags[$key]) !== '') {
                    return mb_substr(trim($tags[$key]), 0, 350);
                }
            }

            return '';
        };
        $fuels = [];
        foreach (['octane_80' => 'АИ-80', 'octane_92' => 'АИ-92', 'octane_95' => 'АИ-95', 'octane_98' => 'АИ-98', 'octane_100' => 'АИ-100', 'diesel' => 'ДТ', 'diesel_winter' => 'Зимнее ДТ', 'winter_diesel' => 'Зимнее ДТ', 'octane_91' => 'АИ-91', 'octane_96' => 'АИ-96', 'octane_98_premium' => 'АИ-98 Premium', 'e85' => 'E85', 'biodiesel' => 'Биодизель', 'lpg' => 'Пропан', 'cng' => 'Метан', 'electricity' => 'Зарядка', 'adblue' => 'AdBlue'] as $k => $label) {
            if ($get('fuel:'.$k) === 'yes') {
                $fuels[] = $label;
            }
        }
        $fuels = array_values(array_unique($fuels));
        $amenities = [];
        foreach (['toilets' => 'Туалет', 'wheelchair' => 'Безбарьерный вход', 'shower' => 'Душ', 'atm' => 'Банкомат', 'payment:cards' => 'Оплата картой', 'compressed_air' => 'Подкачка шин', 'car_wash' => 'Мойка', 'parking' => 'Парковка', 'cafe' => 'Кафе', 'air_conditioning' => 'Кондиционер', 'internet_access' => 'Интернет', 'shop' => 'Магазин', 'drinking_water' => 'Питьевая вода'] as $k => $label) {
            if (in_array($get($k), ['yes', 'wlan', 'free', 'convenience', 'kiosk'], true)) {
                $amenities[] = $label;
            }
        }
        $url = $get('contact:website', 'website', 'url');
        $site = filter_var($url, FILTER_VALIDATE_URL) && in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true) ? $url : null;
        $ref = in_array($row['type'] ?? '', ['way', 'node', 'relation'], true) && is_numeric($row['id'] ?? null) ? 'https://www.openstreetmap.org/'.$row['type'].'/'.(int) $row['id'] : null;
        $address = $get('addr:full') ?: implode(', ', array_filter([$get('addr:city', 'addr:village'), $get('addr:street', 'addr:place'), $get('addr:housenumber')]));

        return compact('fuels', 'amenities', 'site', 'ref', 'address') + ['hours' => $get('opening_hours'), 'phone' => $get('contact:phone', 'phone'), 'brand' => $get('brand', 'operator'), 'about' => $get('description:ru', 'description'), 'stars' => $get('stars'), 'cuisine' => $get('cuisine'), 'rooms' => $get('rooms')];
    }
}
