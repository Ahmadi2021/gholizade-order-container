<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DiscountResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param Request $request
     * @return array
     */
    public function toArray($request): array
    {
        return [
            "id" => $this->resource->id,
            "key" => $this->resource->id,
            "title" => $this->resource->title,
            "code" => $this->resource->code,
            "expired_at" => !strtotime($this->resource->expired_at) ? null : strtotime($this->resource->expired_at)*1000,
            "display_expired_at" => $this->resource->expired_at ? jdate(strtotime($this->resource->expired_at))->format("Y/m/d") : null,
            "usable_count" => $this->resource->usable_count,
            "usage" => $this->resource->usage,
            "type" => $this->resource->is_percentage,
            "value" => $this->resource->value,
            "first_order" => $this->resource->first_order,
            "min_order_price" => $this->resource->min_order_price,
            "max_discount_price" => $this->resource->max_discount_price,
            "is_user_specific" => $this->resource->is_user_specific,
            "user_info" => $this->resource->is_user_specific ? UserSpecificResource::collection($this->resource->discountUsers) : null,
            "is_product_specific" => $this->resource->is_product_specific,
            "product_info" => $this->resource->is_product_specific ? ProductSpecificResource::collection($this->resource->discountProducts) : null,
        ];
    }
}
