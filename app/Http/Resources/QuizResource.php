<?php

namespace App\Http\Resources;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class QuizResource extends JsonResource
{
    private string $title = "";
    private array $gallery = [];
    private bool $status = false;
    private array $productGallery = [];

    private int $userID;

    public function __construct($resource, $userID)
    {
        parent::__construct($resource);
        $this->userID = $userID;
    }

    /**
     * Transform the resource into an array.
     *
     * @param Request $request
     * @return array
     */
    public function toArray($request): array
    {
        return $this->resource->map(function ($item) {
            $this->productGallery = $item->getProductGallery($item->item_id);
            return [
                "id" => $item->item_id,
                "quiz_id" => $this->productGallery["quiz_id"],
                "title" => $this->productGallery["title"],
                "gallery" => $this->productGallery["gallery"],
                "status" => $item->getQuizStatus($this->userID, $this->productGallery["quiz"]["id"])["is_finished"],
            ];
        })->toArray();
    }
}

