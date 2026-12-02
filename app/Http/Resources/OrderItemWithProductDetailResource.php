<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderItemWithProductDetailResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param Request $request
     * @return array
     */
    public function toArray($request): array
    {
        $productInfo = $this->resource->getProductTitle($this);
        return ($productInfo["need_address"])
            ? [
                'id' => $this->id,
                'item_id' => $this->item_id,
                'title' => (!is_null($productInfo)) ? $productInfo['title'] : "",
                'type' => $this->resource->getType(),
                'price' => $this->resource->getItemPrice(),
                'qty' => $this->resource->qty,
                'need_address' => (!is_null($productInfo)) ? $productInfo["need_address"] : "",
            ]
            : [];
    }
}
