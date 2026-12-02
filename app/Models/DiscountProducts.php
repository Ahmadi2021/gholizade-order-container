<?php

namespace App\Models;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DiscountProducts extends Model
{
    use HasFactory;

    protected $table = "discount_product";

    /**
     * Relationship between discount and product is one to many
     * @return BelongsTo
     */
    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class, "discount_id");
    }

    /**
     * Get product info from content container
     * @return null|mixed
     * @throws RequestException
     */


    /**
     * Get to product info from content container
     *
     * @param $itemID
     * @param $packageID
     * @return mixed
     * @throws RequestException
     */
    public function getProductInfo($itemID = null, $packageID = null): mixed
    {
        $dataRequest = [
            'item_id' => $itemID ?? $this->product_id,
            'package_id' => $packageID
        ];
        $baseUrl = config("services.ContentContainer.domain");
        $response = Http::acceptJson()
            ->post(url: $baseUrl . "/getPostInfo", data: $dataRequest)->throw();
        Log::error($response->failed(), [$response->status()]);
        return ($response->successful())
            ? $response->object()->data
            : null;
    }
}
