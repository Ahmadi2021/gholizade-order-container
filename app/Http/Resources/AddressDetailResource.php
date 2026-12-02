<?php

namespace App\Http\Resources;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Resources\Json\JsonResource;

class AddressDetailResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param \Illuminate\Http\Request $request
     * @return array|Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        if ($this->transport_id)
            return [
                'transport' => $this->transmission->title,
                'address' => $this->address,
                'postal_tracking_code' => $this->postal_tracking_code
            ];
        return [
            'transport' => null
        ];
    }
}
