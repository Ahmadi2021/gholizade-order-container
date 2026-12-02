<?php

namespace App\Http\Resources\Transmission;

use Illuminate\Http\Resources\Json\JsonResource;

class TransmissionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param \Illuminate\Http\Request $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'picture' => env('APP_URL') . '/storage/' . $this->picture,
            'price' => $this->price,
        ];
    }
}
