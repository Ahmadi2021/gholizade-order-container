<?php

namespace App\Http\Resources\Transaction;

use Illuminate\Http\Resources\Json\JsonResource;

class CustomersResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return
        [
            'name' => $this['name'],
            'phone' => $this['phone'],
            'education_level' => $this['education_level'],
            'job_id' => $this['job_id'],
            'in_order' => $this['in_order'],
            'type' => $this['type'],
            'tag' => $this['tag'],
        ];



    }
}
