<?php

namespace App\RoadAI\Http;

use App\RoadAI\Services\StaffAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TollController
{
    public function index(Request $request)
    {
        $filter = $request->validate(['road' => 'sometimes|integer|exists:toll_roads,id', 'page' => 'sometimes|integer|min:1|max:10000', 'q' => 'nullable|string|max:60']);
        $roads = DB::table('toll_roads')->get();
        $road = $roads->firstWhere('id', $filter['road'] ?? $roads->first()->id);
        $sections = DB::table('toll_sections')->where('road_id', $road->id)->orderBy('position')->get();
        $points = DB::table('toll_points')->whereIn('section_id', $sections->pluck('id'))->orderBy('id')->get()->groupBy('section_id');
        $nodes = $sections->pluck('origin')->merge($sections->pluck('destination'))->unique();
        $rates = DB::table('toll_tariffs')->where('road_id', $road->id)
            ->when($filter['q'] ?? null, fn ($query, $q) => $query->where(fn ($w) => $w->where('origin', 'like', "%$q%")->orWhere('destination', 'like', "%$q%")))
            ->orderByDesc('id')->paginate(16)->withQueryString();
        $history = DB::table('toll_updates')->where('road_id', $road->id)->latest('id')->limit(6)->get();

        return view('roadai.tolls', compact('roads', 'road', 'rates', 'history', 'sections', 'nodes', 'points'));
    }

    public function save(Request $request)
    {
        $d = $request->validate(['road' => 'required|integer|exists:toll_roads,id', 'action' => 'required|in:section,rate,disable,remove']);
        DB::transaction(function () use ($request, $d) {
            $road = DB::table('toll_roads')->lockForUpdate()->find($d['road']);
            $sections = DB::table('toll_sections')->where('road_id', $road->id);
            $rates = DB::table('toll_tariffs')->where('road_id', $road->id);
            $action = $d['action'];
            if (in_array($action, ['remove', 'disable'])) {
                $id = $request->validate(['id' => 'required|integer|min:1'])['id'];
                if ($action === 'disable') {
                    abort_unless($rates->where('id', $id)->update(['enabled' => false]), 404);
                    $note = 'Отключён тариф №'.$id;
                } else {
                    abort_unless($road->status === 'manual' && (clone $sections)->find($id), 404);
                    DB::table('toll_points')->where('section_id', $id)->delete();
                    $sections->where('id', $id)->delete();
                    $note = 'Удалён участок №'.$id;
                }
            } else {
                $pair = $request->validate(['origin' => 'required|string|max:70', 'destination' => 'required|string|max:70|different:origin'],
                    ['destination.different' => 'Выберите разные пункты въезда и выезда.']);
                if ($action === 'section') {
                    abort_unless($road->status === 'manual', 403);
                    $p = $request->validate(['lat1' => 'required|numeric|between:40,75', 'lat2' => 'required|numeric|between:40,75', 'lon1' => 'required|numeric|between:19,180', 'lon2' => 'required|numeric|between:19,180']);
                    $km = 111.195 * hypot($p['lat1'] - $p['lat2'], ($p['lon1'] - $p['lon2']) * cos(deg2rad($p['lat1'])));
                    if ($km < .3 || $km > 6) {
                        throw ValidationException::withMessages(['lat2' => 'Разместите две точки на одной дороге в 300 м – 6 км друг от друга.']);
                    }
                    if ((clone $sections)->where($pair)->exists() || (clone $sections)->where(['origin' => $pair['destination'], 'destination' => $pair['origin']])->exists()) {
                        throw ValidationException::withMessages(['origin' => 'Участок уже существует. Добавьте тариф нужного направления.']);
                    }
                    $id = DB::table('toll_sections')->insertGetId($pair + ['road_id' => $road->id, 'position' => 1 + $sections->max('position')]);
                    foreach ([1, 2] as $i) {
                        DB::table('toll_points')->insert(['section_id' => $id, 'lat' => $p['lat'.$i], 'lon' => $p['lon'.$i]]);
                    }
                    $note = 'Добавлен участок №'.$id;
                } else {
                    $v = $request->validate(['payment' => 'required|in:cash,m11,tpass,other,ev', 'category' => 'required|integer|between:1,4',
                        'starts' => 'required|date_format:Y-m-d', 'ends' => 'required|date_format:Y-m-d|after_or_equal:starts',
                        'prices' => 'required|array|list|size:5', 'prices.*' => 'required|integer|between:0,1000000'],
                        ['prices.*.required' => 'Укажите стоимость для каждого периода. Для бесплатного проезда введите 0.', 'ends.after_or_equal' => 'Дата окончания раньше начала действия тарифа.']);
                    $legs = $sections->get();
                    $nodes = $legs->pluck('origin')->merge($legs->pluck('destination'));
                    if (! $nodes->containsStrict($pair['origin']) || ! $nodes->containsStrict($pair['destination']) ||
                        ($road->status === 'manual' && ! $legs->contains(fn ($l) => in_array($l->origin, $pair, true) && in_array($l->destination, $pair, true)))) {
                        throw ValidationException::withMessages(['destination' => 'Сначала добавьте участок между этими пунктами.']);
                    }
                    $v['prices'] = json_encode(array_map('intval', $v['prices']));
                    $id = DB::table('toll_tariffs')->insertGetId($v + $pair + ['road_id' => $road->id, 'source' => $road->source]);
                    $note = 'Опубликован тариф №'.$id;
                }
                $note .= ' · '.implode(' → ', $pair);
            }
            StaffAudit::record('toll_'.$action, 'toll_road', $road->id, ['id' => $id]);
            DB::table('toll_updates')->insert(['road_id' => $road->id, 'note' => $note]);
        });

        return to_route('staff.tolls',['road' => $d['road']]);
    }
}
