<?php

namespace App\RoadAI\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class VehicleCatalog
{
    const API = 'https://open.canada.ca/data/api/3/action/package_show?id=98f1a129-f628-4ce4-b24d-6f16bf24dd64';

    const TYPES = ['X' => 'Бензин Regular', 'Z' => 'Бензин Premium', 'D' => 'Дизель', 'E' => 'E85', 'EV' => 'Электро'];

    public static function resources(): array
    {
        $list = Http::timeout(22)->get(self::API)->throw()->json('result.resources');
        $urls = [];
        foreach ($list ?? [] as $r) {
            $url = $r['url'] ?? '';
            if (preg_match('~^https://open\.canada\.ca/data/dataset/98f1a129-f628-4ce4-b24d-6f16bf24dd64/resource/[a-f0-9-]+/download/my\d{4}(?:-\d{4})?-fuel-consumption-ratings(?:-5-cycle)?\.csv$~D', $url)) {
                $urls[] = $url;
            }
        }
        if (count($urls) < 3) {
            throw new RuntimeException('CKAN');
        }

        return $urls;
    }

    public static function compile(array $files): string
    {
        $rows = [];
        foreach ($files as $csv) {
            $lines = explode("\n", trim($csv));
            if (! str_contains(array_shift($lines), 'Combined (L/100 km)')) {
                throw new RuntimeException('CSV');
            }
            foreach ($lines as $line) {
                $r = str_getcsv(trim($line), ',', '"', '');
                if (! isset($r[10],self::TYPES[$r[7] ?? '']) || ! is_numeric($r[0])) {
                    continue;
                }
                $label = implode(' ', [$r[1], $r[2], $r[0], $r[4].'L', $r[6]]);
                if (! mb_check_encoding($label, 'UTF-8')) {
                    $label = mb_convert_encoding($label, 'UTF-8', 'Windows-1252');
                }
                if (mb_strlen($label) > 100 || preg_match('/[\x00-\x1f]/', $label)) {
                    continue;
                }
                foreach ([8, 9, 10] as $i) {
                    if (! is_numeric($r[$i]) || $r[$i] < 0.1 || $r[$i] > 60) {
                        continue 2;
                    }
                }
                $key = preg_replace('/[^a-z0-9]/', '', strtolower($label));
                $rows[$r[0]."\t".$key."\t".$label."\t".$r[7]."\t".$r[8]."\t".$r[9]."\t".$r[10]] = 1;
            }
        }
        krsort($rows, SORT_STRING);

        return implode("\n", array_keys($rows))."\n";
    }

    public function search(string $q): array
    {
        $q = strtr(mb_strtolower($q), ['тесла' => 'tesla', 'лиф' => 'leaf', 'гольф' => 'golf', 'поло' => 'polo', 'пассат' => 'passat', 'субару' => 'subaru', 'цивик' => 'civic', 'аккорд' => 'accord', 'вольво' => 'volvo', 'джип' => 'jeep', 'тойота' => 'toyota', 'камри' => 'camry', 'королла' => 'corolla', 'киа' => 'kia', 'рио' => 'rio', 'лексус' => 'lexus', 'хонда' => 'honda', 'мазда' => 'mazda', 'бмв' => 'bmw', 'ниссан' => 'nissan', 'форд' => 'ford', 'ауди' => 'audi', 'мерседес' => 'mercedes', 'фольксваген' => 'volkswagen', 'хендай' => 'hyundai', 'хёндай' => 'hyundai', 'хундай' => 'hyundai', 'рав4' => 'rav4', 'рено' => 'renault', 'шевроле' => 'chevrolet']);
        $tokens = preg_split('/[^a-z0-9]+/', $q, -1, PREG_SPLIT_NO_EMPTY);
        if (! $tokens || preg_match('/\p{Cyrillic}/u', $q)) {
            return [];
        }
        $path = storage_path('app/private/atlas/vehicles.tsv');
        $result = [];
        foreach ([is_file($path) ? $path : resource_path('roadai/vehicles.tsv'), resource_path('roadai/epa.tsv')] as $file) {
            $f = fopen($file, 'rb');
            while (($line = fgets($f)) !== false) {
                [$year,$key,$label,$code,$city,$highway,$mixed] = explode("\t", trim($line));
                foreach ($tokens as $token) {
                    if (preg_match('/^(19|20)[0-9]{2}$/D', $token) ? $year !== $token : ! str_contains($key, $token)) {
                        continue 2;
                    }
                }
                $result[] = ['model' => $label, 'fuel' => self::TYPES[$code], 'city' => (float) $city, 'highway' => (float) $highway, 'mixed' => (float) $mixed];
                if (count($result) >= 50) {
                    break;
                }
            }
            fclose($f);
            if (count($result) >= 50) {
                break;
            }
        }

        return $result;
    }
}
