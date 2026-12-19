<?php

namespace App\RoadAI\Http;

use App\RoadAI\Services\VehicleCatalog;
use Illuminate\Http\Request;

class VehicleController
{
    public function __invoke(Request $request, VehicleCatalog $catalog)
    {
        $data = $request->validate(['q' => 'required|string|min:2|max:70']);

        return ['items' => $catalog->search($data['q'])];
    }
}
