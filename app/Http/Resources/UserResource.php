<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Log;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param Request $request
     * @return array|null
     */
    public function toArray($request): ?array
    {
        $user = $this->resource->getUserDetail();
        if ($user) {
            $user = $user['data'];
            return [
                'id' => $user['user_id'],
                'name' => $user['name'],
                'email' => $user['email'],
                'phone' => $user['phone']
            ];
        }
        return null;
    }
}
