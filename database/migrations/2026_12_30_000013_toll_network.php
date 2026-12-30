<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('toll_roads', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('operator');
            $t->string('source');
            $t->string('zone')->default('Europe/Moscow');
            $t->string('status')->default('manual');
            $t->timestamp('checked_at')->nullable();
        });
        Schema::create('toll_sections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('road_id')->constrained('toll_roads');
            $t->string('origin');
            $t->string('destination');
            $t->unsignedInteger('position');
            $t->unique(['road_id', 'position']);
        });
        Schema::create('toll_points', function (Blueprint $t) {
            $t->id();
            $t->foreignId('section_id')->constrained('toll_sections');
            $t->decimal('lat', 9, 6);
            $t->decimal('lon', 9, 6);
        });
        Schema::create('toll_tariffs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('road_id')->constrained('toll_roads');
            $t->string('origin');
            $t->string('destination');
            $t->string('payment');
            $t->unsignedTinyInteger('category');
            $t->date('starts');
            $t->date('ends');
            $t->json('prices');
            $t->string('source');
            $t->boolean('enabled')->default(true);
            $t->index(['road_id', 'category', 'payment', 'starts']);
        });
        Schema::create('toll_updates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('road_id')->constrained('toll_roads');
            $t->string('note');
            $t->timestamp('created_at')->useCurrent();
        });

        $id = DB::table('toll_roads')->insertGetId(['name' => 'М-11 · 15–58 км', 'operator' => 'СЗКК', 'source' => 'https://m11-neva.ru/documentation/', 'status' => 'seed']);
        foreach (['М-4 «Дон»', 'М-11 · от 58 км', 'М-12 «Восток»', 'ЦКАД'] as $name) {
            DB::table('toll_roads')->insert(['name' => $name, 'operator' => 'Автодор', 'source' => 'https://www.russianhighways.ru/for_drivers/calculation/']);
        }
        DB::table('toll_roads')->insert(['name' => 'ЗСД', 'operator' => 'Магистраль Северной столицы', 'source' => 'https://nch-spb.com/']);
        $nodes = ['Москва', 'Шереметьево-2', 'Шереметьево-1', 'Зеленоград', 'ЦКАД', 'ММК (А107)', 'Солнечногорск'];
        // Two control points between each pair of junctions, in the northbound direction.
        $pairs = [
            [[55.928788, 37.453271], [55.937257, 37.450376]],
            [[55.958457, 37.392629], [55.954932, 37.385793]],
            [[55.972378, 37.327957], [55.984498, 37.309380]],
            [[56.036754, 37.268970], [56.049270, 37.261438]],
            [[56.091659, 37.197211], [56.094584, 37.190703]],
            [[56.117855, 37.116441], [56.129711, 37.108385]],
        ];
        foreach ($pairs as $i => $pair) {
            $section = DB::table('toll_sections')->insertGetId(['road_id' => $id, 'origin' => $nodes[$i], 'destination' => $nodes[$i + 1], 'position' => $i]);
            foreach ($pair as [$lat,$lon]) {
                DB::table('toll_points')->insert(['section_id' => $section, 'lat' => $lat, 'lon' => $lon]);
            }
        }
        foreach (json_decode(file_get_contents(resource_path('roadai/m11.json')), true, 512, JSON_THROW_ON_ERROR) as $document) {
            $rows = [];
            foreach ($document['rates'] as $key => $groups) {
                [$from,$to] = explode('-', $key);
                foreach ($groups as $g => $prices) {
                    $rows[] = ['road_id' => $id, 'origin' => $nodes[$from], 'destination' => $nodes[$to],
                        'payment' => $document['payment'], 'category' => $g + 1, 'starts' => $document['start'],
                        'ends' => match ($document['start']) {
                            '2026-11-02' => '2026-12-31','2027-01-01' => '2027-01-10',default => '2027-12-31'
                        },
                        'source' => $document['source'], 'prices' => json_encode($prices)];
                }
            }
            DB::table('toll_tariffs')->insert($rows);
        }
    }

    public function down(): void
    {
        foreach (['toll_updates', 'toll_tariffs', 'toll_points', 'toll_sections', 'toll_roads'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
