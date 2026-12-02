<?php

namespace App\Http\Resources\Transaction;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReportSummeryInfoResource extends JsonResource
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
            "description" => $this->resource->description,
            "user" => $this->resource->userInfo['name'],
            "user_id" => $this->resource->userInfo['id'],
            "status" => ($this->resource->is_success) ? "موفق" : "ناموفق",
        ];
    }
}
