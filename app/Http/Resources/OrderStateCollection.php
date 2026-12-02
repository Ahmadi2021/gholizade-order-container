<?php

namespace App\Http\Resources;

use App\Models\OrderState;
use Illuminate\Http\Resources\Json\ResourceCollection;

class OrderStateCollection extends ResourceCollection
{
    /**
     * Transform the resource collection into an array.
     *
     * @param \Illuminate\Http\Request $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'data' => $this->collection->map(function (OrderState $orderState) {
                return [
                    'id' => $orderState->id,
                    'title' => $orderState->title,
                    'type' => $orderState->type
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
