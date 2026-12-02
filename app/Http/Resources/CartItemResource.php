<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CartItemResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param \Illuminate\Http\Request $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {

        $postInfo = $this->resource->getProductTitle($this->resource);
        Log::info($postInfo);
        if (!is_null($postInfo) and array_key_exists("gallery", $postInfo)) {
            if ($postInfo["gallery"]) {
                if ($postInfo["gallery"]["type"] === 'picture')
                    $picture = $postInfo["gallery"]["src"];
                else
                    $picture = $postInfo["gallery"]["cover"];
            } else {
                $picture = "";
            }
        }
        return [
            'id' => $this->id,
            'url' => $postInfo["slug"],
            'title' => $postInfo["title"],
            'need_address' => array_key_exists("need_address", $postInfo) ? $postInfo["need_address"] : false,
            'picture' => $picture ?? (array_key_exists("picture", $postInfo) ? $postInfo["picture"] : ""),
            'qty' => $this->qty,
            'type' => $this->getType(),
            'unit_price' =>($this->resource->services()->exists())
                ? $this->price + $this->discount + $this->resource->services()->sum("price")
                : $this->price + $this->discount,
            'price' => ($this->resource->services()->exists())
                ? $this->price + $this->discount + $this->resource->services()->sum("price")
                : $this->price + $this->discount,
            'discount' => $this->discount * $this->qty,
            'discounted_price' => $this->resource->getItemPrice()
        ];
    }
}
