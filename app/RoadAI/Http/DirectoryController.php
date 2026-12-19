<?php

namespace App\RoadAI\Http;

use App\RoadAI\Services\Places;
use App\RoadAI\Services\TwoGis;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DirectoryController
{
    public function __invoke(Request $request, TwoGis $gis, Places $osm)
    {
        $d = $request->validate(['source' => 'required|in:osm,2gis', 'lat' => 'required|numeric|between:-85,85', 'lon' => 'required|numeric|between:-180,180', 'kind' => 'required|string|max:60', 'ref' => ['nullable', 'required_if:source,osm', 'string', 'regex:~^https://www\.openstreetmap\.org/(node|way|relation)/[0-9]{1,16}$~D']]);
        try {
            $items = $d['source'] === 'osm' ? $osm->refresh($d['ref'], $d['lat'], $d['lon']) : $gis->find($d['lat'], $d['lon'], $d['kind']);

            return response()->json(compact('items'))->header('Cache-Control', 'private, no-store');
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            logger()->warning('RoadAI directory', ['source' => $d['source'], 'type' => $e::class]);

            return response()->json(['message' => 'Справочник не ответил. Сведения из карты остались доступны.'], 503);
        }
    }
}
