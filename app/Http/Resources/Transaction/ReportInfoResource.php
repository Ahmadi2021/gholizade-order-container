<?php

namespace App\Http\Resources\Transaction;

use App\Models\Discount;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReportInfoResource extends JsonResource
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
            "description" => $this->resource->description,
            "user" => $this->getName($this->resource->user_id),
            'price' => $this->resource->price,
            "by" => $this->getName($this->resource->by_user),
            'is_success' => $this->resource->is_success ? "موفق" : "ناموفق",
            'type' => $this->resource->getType(),
            'transaction_id' => $this->resource->transaction_id,
            'created_at' => jdate(strtotime($this->resource->created_at))->format('Y/m/d H:i'),
            'updated_at' => jdate(strtotime($this->resource->updated_at))->format('Y/m/d H:i'),
        ];
    }

    /**
     * Get name of user
     * @param int $userId
     * @return string|null
     * @throws RequestException
     */
    private function getName(int $userId): string|null
    {
        $response = Discount::getUser($userId);
        return $response->successful()
            ? $response->object()->data->name
            : null;
    }
}
