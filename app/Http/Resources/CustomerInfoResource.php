<?php

namespace App\Http\Resources;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CustomerInfoResource extends JsonResource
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
            "updated_at" => jdate(strtotime($this->resource->updated_at))->format("Y/m/d"),
            "user" => $this->getUserInfo(),
        ];
    }

    /**
     * Get customer's info from user-container
     */
    private function getUserInfo(): array
    {
        $data = Http::acceptJson()
            ->baseUrl(config("services.UserContainer.domain"))
            ->post(
                url: "/getUsersSummeryDetail",
                data: [
                    "user_ids" => [$this->resource->user_id],
                    "withPhone" => true
                ])->json()["data"];
        return collect($data)->map(function($item){
           unset($item['id'],$item['value'],$item["label"],$item["avatar"],$item["created_at"]);
           return $item;
        })->toArray();
    }
}
