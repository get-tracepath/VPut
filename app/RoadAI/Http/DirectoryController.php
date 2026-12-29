<?php

namespace App\RoadAI\Http;

use App\RoadAI\Services\Places;
use App\RoadAI\Services\TwoGis;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DirectoryController
{
    public function map(Request $request, TwoGis $gis)
    {
        $d = $request->validate([
            'action' => 'required|in:inspect,search,suggest,building',
            'lat' => 'required|numeric|between:-85,85',
            'lon' => 'required|numeric|between:-180,180',
            'id' => ['nullable', 'required_if:action,building', 'string', 'regex:/^[0-9]{1,24}$/D'],
            'bounds' => 'sometimes|array:west,east,south,north',
            'bounds.west' => 'required_with:bounds|numeric|between:-180,180',
            'bounds.east' => 'required_with:bounds|numeric|between:-180,180|gt:bounds.west',
            'bounds.south' => 'required_with:bounds|numeric|between:-85,85',
            'bounds.north' => 'required_with:bounds|numeric|between:-85,85|gt:bounds.south',
            'page' => 'sometimes|integer|between:1,50',
            'q' => 'nullable|required_if:action,search,suggest|string|min:2|max:140',
        ]);

        try {
            return ['items' => $gis->mapItems($d)];
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            logger()->warning('VPut map catalog', ['type' => $e::class]);

            return response()->json(['message' => 'Справочник 2ГИС временно недоступен.'], 503);
        }
    }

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
