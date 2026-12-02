<?php

namespace App\Http\Resources;

use App\Models\Discount;
use App\Models\OrderItem;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Log;
use SebastianBergmann\LinesOfCode\LinesOfCode;

class ProductSpecificResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param Request $request
     * @return array
     * @throws RequestException
     */
    public function toArray($request): array
    {
        return [
            "key" => $this->resource->product_id,
            "value" => $this->getTitle(),
        ];
    }

    /**
     * Get title of product from content container
     * @return null|string
     * @throws RequestException
     */
    private function getTitle(): null|string
    {
        $response = $this->resource->getProductInfo();
        return ($response)
            ? $response->title
            : null;
    }
}
