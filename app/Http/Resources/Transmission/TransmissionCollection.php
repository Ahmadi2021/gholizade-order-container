<?php

namespace App\Http\Resources\Transmission;

use Illuminate\Http\Resources\Json\ResourceCollection;

class TransmissionCollection extends ResourceCollection
{
    /**
     * Transform the resource collection into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'data' => $this->collection->map(function ($transmission) {
                return [
                    'key' => $transmission->id,
                    'id' => $transmission->id,
                    'title' => $transmission->title,
                    'status' => $transmission->status,
                ];
            }),
            'total' => $this->total(),
            'count' => $this->count(),
            'per_page' => $this->perPage(),
            'current_page' => $this->currentPage(),
            'total_pages' => $this->lastPage()
        ];
    }
}
