<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Transmission\TransmissionResource;
use App\Models\Transmission;

class TransmissionController extends Controller
{
    public function getActiveTransmissions(){
        $transmissions=Transmission::query()->where('status','active')->get();
        return TransmissionResource::collection($transmissions);
    }
}
