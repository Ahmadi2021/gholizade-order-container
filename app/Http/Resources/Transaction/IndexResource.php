<?php

namespace App\Http\Resources\Transaction;

use App\Models\Discount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class IndexResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param Request $request
     * @return array
     */
    public function toArray($request): array
    {
        $user = $this->resource->user;
        $byUser = ($this->resource->user_id === $this->resource->by_user) ? $this->resource->user : $this->resource->byUser;
        return [
            'id' => $this->resource->id,
            'type' => $this->resource->getType(),
            'description' => $this->resource->description,
            'price' => $this->resource->price,

            'user' => ($user) ? $user->name : null,
            'phone' => ($user) ? $user->phone : null,
            'items' => $this->resource->getItems(),
            'is_success' => (bool)$this->resource->is_success,

            'transaction_id' => $this->resource->transaction_id,
            'by' => ($byUser) ? $byUser->name : null,
            'created_at' => jdate(strtotime($this->resource->created_at))->format('Y/m/d H:i'),
            'updated_at' => jdate(strtotime($this->resource->updated_at))->format('Y/m/d H:i'),
        ];
    }
}
