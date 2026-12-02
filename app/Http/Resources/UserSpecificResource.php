<?php

namespace App\Http\Resources;

use App\Models\Discount;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserSpecificResource extends JsonResource
{

    private string $column;
    private $user;

    public function __construct($resource, $column = "user_id")
    {
        $this->resource = $resource;
        $this->column = $column;
        $this->getUser();
    }

    private function getUser()
    {
        $response = Discount::getUser($this->resource->user_id);
        $this->user = (($response->successful()) ? ($response->object()->data) : null);
    }

    /**
     * Transform the resource into an array.
     *
     * @param Request $request
     * @return array
     * @throws RequestException
     */
    public function toArray($request): array
    {
        $column = $this->column;
        return [
            "key" => $this->resource->$column,
            "value" => $this->getName(),
            "phone" => $this->getPhone()
        ];
    }

    /**
     * Get name of user
     * @return string|null
     * @throws RequestException
     */
    private function getName(): string|null
    {
        return $this->user
            ? $this->user->name
            : null;
    }

    private function getPhone()
    {
        return $this->user
            ? $this->user->phone
            : null;
    }
}
